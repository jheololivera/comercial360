<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReporteVentas
{
    public function ventas(): Builder
    {
        return DB::table('ventas as v')->where('v.negocio_historico->moneda', 'BOB');
    }

    public function historial(?PeriodoReporte $periodo, array $filtros): Builder
    {
        $query = $this->ventas()->join('pagos as pago', 'pago.venta_id', '=', 'v.id');
        $periodo?->aplicar($query, 'v.fecha');
        foreach (['vendedor' => 'v.vendedor', 'cliente' => "v.cliente_historico->>'nombre'"] as $campo => $columna) {
            if (isset($filtros[$campo])) {
                $this->buscar($query, $columna, $filtros[$campo]);
            }
        }
        foreach (['estado' => 'v.estado', 'metodo' => 'pago.metodo'] as $campo => $columna) {
            if (isset($filtros[$campo])) {
                $query->where($columna, $filtros[$campo]);
            }
        }
        if (array_intersect_key($filtros, array_flip(['producto', 'categoria_id', 'marca_id']))) {
            $query->whereExists(function (Builder $lineas) use ($filtros) {
                $lineas->from('detalle_ventas as d')->join('productos as p', 'p.id', '=', 'd.producto_id')
                    ->whereColumn('d.venta_id', 'v.id');
                foreach (['categoria_id', 'marca_id'] as $campo) {
                    if (isset($filtros[$campo])) {
                        $lineas->where("p.{$campo}", $filtros[$campo]);
                    }
                }
                if (isset($filtros['producto'])) {
                    $this->buscar($lineas, "d.nombre || ' ' || d.sku", $filtros['producto']);
                }
            });
        }

        return $query->select('v.id', 'v.numero', 'v.fecha', 'v.vendedor', 'pago.metodo', 'v.estado', 'v.subtotal', 'v.descuento', 'v.total')
            ->selectRaw("v.cliente_historico->>'nombre' AS cliente")
            ->selectSub(DB::table('detalle_ventas')->whereColumn('venta_id', 'v.id')->selectRaw('SUM(cantidad)'), 'cantidad');
    }

    public function totalesHistorial(Builder $historial): object
    {
        return DB::query()->fromSub($historial, 'ventas_filtradas')->selectRaw(
            'COUNT(*) AS ventas, COALESCE(SUM(cantidad), 0) AS cantidad, ROUND(COALESCE(SUM(subtotal), 0), 2) AS subtotal,
            ROUND(COALESCE(SUM(descuento), 0), 2) AS descuento, ROUND(COALESCE(SUM(total), 0), 2) AS total,
            ROUND(COALESCE(AVG(total), 0), 2) AS ticket'
        )->first();
    }

    private function buscar(Builder $query, string $columna, string $texto): void
    {
        $patron = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($texto)).'%';
        $query->whereRaw("LOWER({$columna}) LIKE ? ESCAPE '!'", [$patron]);
    }

    private function eventos(PeriodoReporte $periodo): Builder
    {
        $ventas = $periodo->aplicar($this->ventas(), 'v.fecha')
            ->selectRaw('v.id, v.usuario_id, v.fecha AS instante, v.total, 1 AS signo');
        $anulaciones = $periodo->aplicar($this->ventas(), 'v.anulado_en')
            ->selectRaw('v.id, v.usuario_id, v.anulado_en AS instante, v.importe_revertido AS total, -1 AS signo');

        return DB::query()->fromSub($ventas->unionAll($anulaciones), 'e');
    }

    public function indicadores(PeriodoReporte $periodo): object
    {
        $eventos = $this->eventos($periodo)
            ->selectRaw('ROUND(COALESCE(SUM(total * signo), 0), 2) AS ingresos,
                COUNT(CASE WHEN signo = 1 THEN 1 END) AS ventas,
                COUNT(CASE WHEN signo = -1 THEN 1 END) AS anuladas,
                ROUND(COALESCE(AVG(CASE WHEN signo = 1 THEN total END), 0), 2) AS ticket');
        $lineas = $this->rentabilidad($periodo)->first();

        return (object) [...(array) $eventos->first(), 'cantidad' => $lineas->cantidad, 'costo' => $lineas->costo,
            'ganancia' => $lineas->ganancia, 'margen' => $lineas->margen];
    }

    public function evolucion(PeriodoReporte $periodo): array
    {
        $filas = $this->rentabilidad($periodo, 'periodo')->get()->keyBy('id');
        if ($filas->isEmpty()) {
            return [];
        }
        $dias = [];
        for ($dia = $periodo->inicio; $dia < $periodo->fin; $dia = $dia->addDay()) {
            $fecha = $dia->toDateString();
            $dias[] = $filas[$fecha] ?? ['id' => $fecha, 'nombre' => $fecha, 'ingresos' => '0.00', 'ganancia' => '0.00'];
        }

        return $dias;
    }

    public function rentabilidad(PeriodoReporte $periodo, ?string $grupo = null): Builder
    {
        $query = $this->eventos($periodo)->join('detalle_ventas as d', 'd.venta_id', '=', 'e.id');
        $query->selectRaw('COALESCE(SUM(d.cantidad * e.signo), 0) AS cantidad,
            ROUND(COALESCE(SUM(d.subtotal * e.signo), 0), 2) AS ingresos,
            ROUND(COALESCE(SUM(d.costo_total * e.signo), 0), 6) AS costo,
            ROUND(COALESCE(SUM((d.subtotal - d.costo_total) * e.signo), 0), 6) AS ganancia,
            ROUND(100.0 * SUM((d.subtotal - d.costo_total) * e.signo) / NULLIF(SUM(d.subtotal * e.signo), 0), 2) AS margen');

        if ($grupo === null) {
            return $query;
        }
        if (in_array($grupo, ['producto', 'categoria', 'marca'], true)) {
            $query->join('productos as p', 'p.id', '=', 'd.producto_id');
        }
        if ($grupo === 'vendedor') {
            $query->join('users as u', 'u.id', '=', 'e.usuario_id');
        }
        if ($grupo === 'venta') {
            $query->join('ventas as v', 'v.id', '=', 'e.id')->where('e.signo', 1)
                ->havingRaw('SUM(d.subtotal - d.costo_total) < 0');
        }
        if ($grupo === 'categoria') {
            $query->join('categorias as c', 'c.id', '=', 'p.categoria_id');
        }
        if ($grupo === 'marca') {
            $query->join('marcas as m', 'm.id', '=', 'p.marca_id');
        }
        [$id, $nombre] = match ($grupo) {
            'producto' => ['p.id', 'p.nombre'],
            'categoria' => ['c.id', 'c.nombre'],
            'marca' => ['m.id', 'm.nombre'],
            'vendedor' => ['u.id', 'u.name'],
            'venta' => ['v.id', 'v.numero'],
            'periodo' => [PeriodoReporte::dia('e.instante'), PeriodoReporte::dia('e.instante')],
        };

        return $query->selectRaw("{$id} AS id, {$nombre} AS nombre")->groupByRaw($id === $nombre ? $id : "{$id}, {$nombre}");
    }

    public function cobros(PeriodoReporte $periodo): array
    {
        $pagos = $periodo->aplicar($this->ventas()->join('pagos as p', 'p.venta_id', '=', 'v.id'), 'p.registrado_en')
            ->selectRaw('p.metodo, SUM(p.importe) AS importe')->groupBy('p.metodo')->pluck('importe', 'metodo');
        $reembolsos = $periodo->aplicar($this->ventas(), 'v.reembolsado_en')
            ->selectRaw('v.metodo_reembolso, SUM(v.importe_reembolsado) AS importe')->groupBy('v.metodo_reembolso')->pluck('importe', 'metodo_reembolso');
        $cierre = $periodo->fin->utc()->toDateTimeString();
        $pendientes = $this->ventas()->where('v.anulado_en', '<', $cierre)
            ->where(fn (Builder $query) => $query->whereNull('v.reembolsado_en')->orWhere('v.reembolsado_en', '>=', $cierre))
            ->selectRaw('COALESCE(SUM(v.importe_revertido), 0) AS importe')->first()->importe;
        $filas = collect(['EFECTIVO', 'QR'])->map(function ($metodo) use ($pagos, $reembolsos) {
            return ['metodo' => $metodo, 'cobros' => $pagos[$metodo] ?? '0.00', 'reembolsos' => $reembolsos[$metodo] ?? '0.00',
                'neto' => bcsub((string) ($pagos[$metodo] ?? 0), (string) ($reembolsos[$metodo] ?? 0), 2)];
        });

        return [
            'metodos' => $filas,
            'reembolsos' => bcadd((string) ($reembolsos['EFECTIVO'] ?? 0), (string) ($reembolsos['QR'] ?? 0), 2),
            'pendientes' => $pendientes,
            'neto' => bcadd($filas[0]['neto'], $filas[1]['neto'], 2),
        ];
    }
}
