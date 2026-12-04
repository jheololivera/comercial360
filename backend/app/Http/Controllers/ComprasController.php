<?php

namespace App\Http\Controllers;

use App\Http\Requests\LineasInventario;
use App\Http\Resources\CompraResource;
use App\Models\Compra;
use App\Models\Producto;
use App\Services\GestionCompras;
use Illuminate\Http\Request;

class ComprasController extends Controller
{
    public function index(Request $request)
    {
        return CompraResource::collection(Compra::with('proveedor')
            ->when(! $request->user()->can('manage', Producto::class), fn ($query) => $query->where('usuario_id', $request->user()->id))
            ->latest('id')->paginate(20));
    }

    public function show(Request $request, int $id): CompraResource
    {
        $compra = Compra::with(['proveedor', 'detalles.producto'])->findOrFail($id);
        abort_unless($request->user()->can('manage', Producto::class) || $compra->usuario_id === $request->user()->id, 403);

        return new CompraResource($compra);
    }

    public function store(Request $request, GestionCompras $compras): CompraResource
    {
        return $this->guardar($request, $compras, null);
    }

    public function update(Request $request, GestionCompras $compras, int $id): CompraResource
    {
        return $this->guardar($request, $compras, $id);
    }

    public function confirm(Request $request, GestionCompras $compras, int $id): CompraResource
    {
        return new CompraResource($compras->confirmar($id, $request->user()->id)->load(['proveedor', 'detalles.producto']));
    }

    public function cancel(Request $request, GestionCompras $compras, int $id): CompraResource
    {
        $data = $request->validate(['motivo' => ['required', 'string', 'max:1000']]);

        return new CompraResource($compras->anular($id, $request->user()->id, $data['motivo'])->load(['proveedor', 'detalles.producto']));
    }

    private function guardar(Request $request, GestionCompras $compras, ?int $id): CompraResource
    {
        $admin = $request->user()->can('manage', Producto::class);
        $datos = $request->validate([
            'proveedor_id' => ['required', 'integer', 'exists:proveedores,id'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'comprobante' => ['nullable', 'string', 'max:120'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'total' => ['missing'],
            'estado' => ['missing'],
            ...LineasInventario::reglas($admin),
        ], [
            'proveedor_id.*' => 'Selecciona un proveedor válido.',
            'fecha.*' => 'Revisa la fecha de la recepción.',
            'lineas.required' => 'Agrega al menos un producto a la recepción.',
            'lineas.*.producto_id.exists' => 'Uno de los productos seleccionados ya no está disponible.',
            'lineas.*.producto_id.distinct' => 'Cada producto debe aparecer una sola vez.',
            'lineas.*.cantidad.*' => 'Revisa la cantidad de cada producto.',
            'lineas.*.costo_unitario.regex' => 'Ingresa un costo unitario válido de hasta seis decimales.',
            'lineas.*.costo_unitario.required' => 'Ingresa el costo unitario de todos los productos.',
        ]);

        return new CompraResource($compras->guardar($datos, $request->user()->id, $id, $admin)->load(['proveedor', 'detalles.producto']));
    }
}
