<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReporteRequest;
use App\Models\Venta;
use App\Services\ExportacionReporte;
use App\Services\PeriodoReporte;
use App\Services\ReporteCompras;
use App\Services\ReporteExistencias;
use App\Services\ReporteVentas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class ReportesController extends Controller
{
    private const VENTAS = [
        'numero' => 'Nota', 'fecha' => 'Fecha (America/La_Paz)', 'vendedor' => 'Vendedor', 'cliente' => 'Cliente',
        'metodo' => 'Pago', 'estado' => 'Estado', 'cantidad' => 'Unidades', 'subtotal' => 'Subtotal (BOB)',
        'descuento' => 'Descuento (BOB)', 'total' => 'Total (BOB)',
    ];

    private const INVENTARIO = [
        'sku' => 'SKU', 'nombre' => 'Producto', 'stock_actual' => 'Stock actual', 'stock_minimo' => 'Stock mínimo',
        'valor' => 'Valor (BOB)', 'entradas' => 'Entradas', 'salidas' => 'Salidas', 'vendidos' => 'Unidades vendidas',
    ];

    public function __construct(
        private ReporteVentas $ventas,
        private ReporteExistencias $existencias,
        private ReporteCompras $compras,
    ) {}

    public function dashboard(ReporteRequest $request): array
    {
        $periodo = PeriodoReporte::desde($request->validated());
        $anterior = $periodo->anterior();

        return [
            'periodo' => $periodo->limites(),
            'indicadores' => $this->ventas->indicadores($periodo),
            'inventario' => $this->existencias->indicadores(true),
            'cobros' => $this->ventas->cobros($periodo),
            'anterior' => ['periodo' => $anterior->limites(), 'indicadores' => $this->ventas->indicadores($anterior)],
            'graficos' => [
                'evolucion' => $this->ventas->evolucion($periodo),
                'categorias' => $this->ventas->rentabilidad($periodo, 'categoria')->orderByDesc('ingresos')->orderBy('id')->limit(10)->get(),
                'productos' => $this->ventas->rentabilidad($periodo, 'producto')->orderByDesc('cantidad')->orderBy('id')->limit(10)->get(),
                'ganancias' => $this->ventas->rentabilidad($periodo, 'producto')->orderByDesc('ganancia')->orderBy('id')->limit(10)->get(),
                'vendedores' => $this->ventas->rentabilidad($periodo, 'vendedor')->orderByDesc('ingresos')->orderBy('id')->limit(10)->get(),
            ],
        ];
    }

    public function operativo(Request $request): array
    {
        $hoy = PeriodoReporte::desde([], 'hoy');
        $propias = $this->ventas->historial($hoy, ['estado' => 'CONFIRMADA'])->where('v.usuario_id', $request->user()->id);
        $ultimas = $this->ventas->historial(null, [])->where('v.usuario_id', $request->user()->id)
            ->orderByDesc('v.fecha')->orderByDesc('v.id')->limit(5)->get();

        return [
            'periodo' => $hoy->limites(),
            'indicadores' => $this->ventas->totalesHistorial($propias),
            'inventario' => $this->existencias->indicadores(false),
            'alertas' => $this->existencias->alertasOperativas(),
            'ultimas' => $ultimas,
        ];
    }

    public function index(ReporteRequest $request, string $tipo): array
    {
        $filtros = $request->validated();
        $periodo = PeriodoReporte::desde($filtros);
        $pagina = (int) ($filtros['page'] ?? 1);
        $datos = match ($tipo) {
            'ventas' => $this->historial($periodo, $filtros, $pagina),
            'rentabilidad' => [
                'totales' => $this->ventas->rentabilidad($periodo)->first(),
                'filas' => $this->ventas->rentabilidad($periodo, $filtros['grupo'] ?? 'producto')
                    ->orderByDesc('ganancia')->orderBy('id')->paginate(20, page: $pagina),
            ],
            'inventario' => [
                'totales' => $this->existencias->indicadores(true),
                'filas' => $this->existencias->inventario($periodo, $filtros)->paginate(20, page: $pagina),
            ],
            'compras' => $this->compras->datos($periodo, $pagina),
            'cobros' => $this->ventas->cobros($periodo),
        };

        return ['periodo' => $periodo->limites(), ...$datos];
    }

    private function historial(PeriodoReporte $periodo, array $filtros, int $pagina): array
    {
        $historial = $this->ventas->historial($periodo, $filtros);

        return [
            'totales' => $this->ventas->totalesHistorial(clone $historial),
            'filas' => $historial->orderByDesc('v.fecha')->orderByDesc('v.id')->paginate(20, page: $pagina),
        ];
    }

    public function exportar(ReporteRequest $request, string $tipo, string $formato)
    {
        $filtros = $request->validated();
        $periodo = PeriodoReporte::desde($filtros);
        $nombre = "reporte-{$tipo}.{$formato}";
        if ($formato === 'pdf') {
            abort_unless($tipo === 'ventas', 404);
            $totales = $this->ventas->totalesHistorial($this->ventas->historial($periodo, $filtros));

            return Pdf::setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
                ->loadView('reportes.ventas', ['totales' => $totales, 'periodo' => $periodo->limites(), 'filtros' => $filtros])
                ->setPaper('a4')->download($nombre);
        }
        if ($tipo === 'ventas') {
            $columnas = self::VENTAS;
            $consulta = $this->ventas->historial($periodo, $filtros)->orderByDesc('v.fecha')->orderByDesc('v.id');
            $fecha = DB::getDriverName() === 'pgsql'
                ? "to_char(v.fecha AT TIME ZONE 'America/La_Paz', 'YYYY-MM-DD HH24:MI:SS')"
                : "datetime(v.fecha, '-4 hours')";
            $consulta = DB::query()->fromSub($consulta, 'v')
                ->select(array_diff(array_keys($columnas), ['fecha']))->selectRaw("{$fecha} AS fecha")
                ->orderByDesc('v.fecha')->orderByDesc('v.id');
        } else {
            $columnas = self::INVENTARIO;
            $consulta = $this->existencias->inventario($periodo, $filtros);
        }
        $archivo = new ExportacionReporte($consulta, $columnas);

        return $formato === 'csv' ? $archivo->csv($nombre) : Excel::download($archivo, $nombre);
    }
}
