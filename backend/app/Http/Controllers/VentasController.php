<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegistrarVentaRequest;
use App\Http\Resources\VentaResource;
use App\Models\Venta;
use App\Services\GestionVentas;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class VentasController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'numero' => ['nullable', 'string', 'max:32'],
            'cliente' => ['nullable', 'string', 'max:150'],
            'vendedor' => ['nullable', 'string', 'max:150'],
            'estado' => ['nullable', Rule::in(['CONFIRMADA', 'ANULADA'])],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])],
        ]);
        $query = Venta::with('pagos')->when(! $request->user()->can('manage', Venta::class), fn ($query) => $query->where('usuario_id', $request->user()->id));
        $json = DB::getDriverName() === 'pgsql' ? 'json_build_object' : 'json_object';
        $query->select(['id', 'numero', 'fecha', 'vendedor', 'cliente_historico', 'estado', 'subtotal', 'descuento',
            'total', 'anulado_en', 'importe_revertido', 'metodo_reembolso', 'importe_reembolsado', 'reembolsado_en', 'motivo_anulacion'])
            ->selectRaw("{$json}('moneda', negocio_historico->'moneda', 'ancho', negocio_historico->'ancho') AS negocio_historico");
        foreach (['numero' => 'numero', 'cliente' => "cliente_historico->>'nombre'", 'vendedor' => 'vendedor'] as $field => $column) {
            if (isset($data[$field])) {
                $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($data[$field])).'%';
                $query->whereRaw("lower({$column}) LIKE ? ESCAPE '!'", [$pattern]);
            }
        }
        if (isset($data['estado'])) {
            $query->where('estado', $data['estado']);
        }
        if (isset($data['desde'])) {
            $query->where('fecha', '>=', Carbon::parse($data['desde'], 'America/La_Paz')->utc());
        }
        if (isset($data['hasta'])) {
            $query->where('fecha', '<', Carbon::parse($data['hasta'], 'America/La_Paz')->addDay()->utc());
        }

        return VentaResource::collection($query->latest('id')->paginate(20));
    }

    public function store(RegistrarVentaRequest $request, GestionVentas $ventas): VentaResource
    {
        return $this->resource($ventas->vender($request->validated(), $request->user()));
    }

    public function show(Venta $venta): VentaResource
    {
        Gate::authorize('view', $venta);

        return $this->resource($venta);
    }

    public function cancel(Request $request, Venta $venta, GestionVentas $ventas): VentaResource
    {
        $data = $request->validate(['motivo' => ['required', 'string', 'max:1000'], 'confirmar' => ['accepted']]);

        return $this->resource($ventas->anular($venta->id, $request->user(), $data['motivo']));
    }

    public function refund(Request $request, Venta $venta, GestionVentas $ventas): VentaResource
    {
        $data = $request->validate(['metodo' => ['required', Rule::in(['EFECTIVO', 'QR'])], 'confirmar' => ['accepted']]);

        return $this->resource($ventas->reembolsar($venta->id, $request->user(), $data['metodo']));
    }

    public function note(Request $request, Venta $venta)
    {
        Gate::authorize('view', $venta);
        $data = $request->validate(['formato' => ['nullable', Rule::in(['a4', 'termico'])]]);
        $venta->load(['detalles.unidades', 'pagos']);
        $thermal = ($data['formato'] ?? 'a4') === 'termico';
        $width = (int) $venta->negocio_historico['ancho'];
        $pdf = Pdf::setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->loadView('ventas.nota', ['venta' => $venta, 'thermal' => $thermal])
            ->setPaper($thermal ? [0, 0, $width * 72 / 25.4, 230 * 72 / 25.4] : 'a4');

        return $pdf->stream("nota-{$venta->numero}.pdf");
    }

    private function resource(Venta $venta): VentaResource
    {
        return new VentaResource($venta->load(['detalles.unidades', 'pagos']));
    }
}
