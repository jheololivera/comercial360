<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class ReporteCompras
{
    public function datos(PeriodoReporte $periodo, int $pagina): array
    {
        $compras = $periodo->aplicar(DB::table('compras as c'), 'c.fecha', civil: true)->whereNotNull('c.confirmado_en');
        $confirmadas = (clone $compras)->where('c.estado', 'CONFIRMADA');
        $anuladas = $periodo->aplicar(DB::table('compras as c'), 'c.anulado_en');
        $porProveedor = (clone $confirmadas)->join('proveedores as p', 'p.id', '=', 'c.proveedor_id')
            ->groupBy('p.id', 'p.nombre')->selectRaw('p.nombre, COUNT(*) AS compras, SUM(c.total) AS total')
            ->orderByDesc('total')->orderBy('p.id')->paginate(20, pageName: 'page', page: $pagina);
        $lineas = $compras->join('detalle_compras as d', 'd.compra_id', '=', 'c.id')
            ->join('productos as p', 'p.id', '=', 'd.producto_id')
            ->join('proveedores as pr', 'pr.id', '=', 'c.proveedor_id')
            ->select('c.id', 'c.fecha', 'c.estado', 'pr.nombre as proveedor', 'p.nombre as producto', 'd.cantidad', 'd.costo_unitario', 'd.subtotal')
            ->orderByDesc('c.fecha')->orderBy('d.id')->paginate(20, pageName: 'page', page: $pagina);

        return [
            'totales' => (clone $confirmadas)->selectRaw('COUNT(*) AS compras, COALESCE(SUM(c.total), 0) AS total')->first(),
            'anuladas' => (clone $anuladas)->selectRaw('COUNT(*) AS compras, COALESCE(SUM(c.total), 0) AS total')->first(),
            'proveedores' => $porProveedor,
            'evolucion' => $confirmadas->groupBy('c.fecha')->orderBy('c.fecha')->selectRaw('c.fecha AS nombre, SUM(c.total) AS total')->get(),
            'filas' => $lineas,
            'cancelaciones' => $anuladas->join('proveedores as p', 'p.id', '=', 'c.proveedor_id')
                ->select('c.id', 'p.nombre as proveedor', 'c.fecha', 'c.anulado_en', 'c.total')
                ->orderByDesc('c.anulado_en')->orderBy('c.id')->paginate(20, pageName: 'page', page: $pagina),
        ];
    }
}
