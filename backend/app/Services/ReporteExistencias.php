<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReporteExistencias
{
    public function alertasOperativas(): Collection
    {
        return DB::table('productos')->where('activo', true)->whereColumn('stock_actual', '<=', 'stock_minimo')
            ->orderBy('stock_actual')->orderBy('id')->limit(5)->get(['id', 'sku', 'nombre', 'stock_actual', 'stock_minimo']);
    }

    public function indicadores(bool $financiero): object
    {
        $query = DB::table('productos as p')->where('p.activo', true)->selectRaw(
            'COUNT(CASE WHEN p.stock_actual > 0 THEN 1 END) AS disponibles,
            COUNT(CASE WHEN p.stock_actual = 0 THEN 1 END) AS agotados,
            COUNT(CASE WHEN p.stock_actual > 0 AND p.stock_actual <= p.stock_minimo THEN 1 END) AS bajos'
        );
        $datos = $query->first();
        if ($financiero) {
            $datos->valor = DB::query()->fromSub($this->valoracion(), 'existencias')
                ->selectRaw('ROUND(COALESCE(SUM(valor), 0), 2) AS valor')->first()->valor;
        }

        return $datos;
    }

    private function valoracion(): Builder
    {
        $series = DB::table('unidades_producto')->where('estado', 'DISPONIBLE')
            ->groupBy('producto_id')->selectRaw('producto_id, SUM(costo_adquisicion) AS valor_series');

        return DB::table('productos as p')->leftJoinSub($series, 's', 's.producto_id', '=', 'p.id')
            ->select('p.id', 'p.sku', 'p.nombre', 'p.activo', 'p.stock_actual', 'p.stock_minimo')
            ->selectRaw('CASE WHEN p.requiere_serie THEN COALESCE(s.valor_series, 0) ELSE p.stock_actual * p.costo_promedio END AS valor');
    }

    public function inventario(PeriodoReporte $periodo, array $filtros): Builder
    {
        $movimientos = $periodo->aplicar(DB::table('movimientos_inventario'), 'registrado_en')
            ->groupBy('producto_id')->selectRaw('producto_id,
                SUM(CASE WHEN cantidad > 0 THEN cantidad ELSE 0 END) AS entradas,
                SUM(CASE WHEN cantidad < 0 THEN -cantidad ELSE 0 END) AS salidas');
        $ventas = $periodo->aplicar(DB::table('ventas as v')->join('detalle_ventas as d', 'd.venta_id', '=', 'v.id'), 'v.fecha')
            ->where(fn (Builder $query) => $query->whereNull('v.anulado_en')->orWhere('v.anulado_en', '>=', $periodo->fin->utc()->toDateTimeString()))
            ->groupBy('d.producto_id')->selectRaw('d.producto_id, SUM(d.cantidad) AS vendidos');
        $query = $this->valoracion()->leftJoinSub($movimientos, 'm', 'm.producto_id', '=', 'p.id')
            ->leftJoinSub($ventas, 'v', 'v.producto_id', '=', 'p.id')
            ->selectRaw('COALESCE(m.entradas, 0) AS entradas, COALESCE(m.salidas, 0) AS salidas, COALESCE(v.vendidos, 0) AS vendidos');
        match ($filtros['disponibilidad'] ?? null) {
            'bajo' => $query->where('p.activo', true)->where('p.stock_actual', '>', 0)->whereColumn('p.stock_actual', '<=', 'p.stock_minimo'),
            'agotado' => $query->where('p.activo', true)->where('p.stock_actual', 0),
            'sin_ventas' => $query->whereNull('v.vendidos'),
            'rotacion' => $query->whereNotNull('v.vendidos')->orderByDesc('vendidos'),
            default => null,
        };

        return $query->orderBy('p.id');
    }
}
