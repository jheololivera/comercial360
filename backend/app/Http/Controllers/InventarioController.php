<?php

namespace App\Http\Controllers;

use App\Http\Requests\LineasInventario;
use App\Models\Producto;
use App\Models\UnidadProducto;
use App\Services\Inventario;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InventarioController extends Controller
{
    public function initial(Request $request, Inventario $inventario)
    {
        $data = $request->validate(LineasInventario::reglas(true));
        $inventario->operacion($data['lineas'], 'INVENTARIO_INICIAL', 'Conteo de inventario inicial', $request->user()->id);

        return response()->noContent();
    }

    public function adjustment(Request $request, Inventario $inventario)
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in(['AJUSTE_ENTRADA', 'AJUSTE_SALIDA'])],
            'motivo' => ['required', 'string', 'max:1000'],
            ...LineasInventario::reglas(true, $request->input('tipo') === 'AJUSTE_SALIDA'),
        ]);
        $inventario->operacion($data['lineas'], $data['tipo'], $data['motivo'], $request->user()->id);

        return response()->noContent();
    }

    public function movements(Request $request)
    {
        $data = $request->validate(['producto_id' => ['nullable', 'integer', 'min:1']]);
        $admin = $request->user()->can('manage', Producto::class);
        $fields = [
            'm.id', 'm.producto_id', 'p.nombre', 'p.sku', 'm.usuario_id', 'm.tipo', 'm.cantidad',
            'm.stock_anterior', 'm.stock_posterior', 'm.detalle_compra_id', 'm.referencia', 'm.registrado_en', 'u.serie',
        ];
        if ($admin) {
            $fields[] = 'm.motivo';
        }

        return DB::table('movimientos_inventario as m')->join('productos as p', 'p.id', '=', 'm.producto_id')
            ->leftJoin('unidades_producto as u', 'u.id', '=', 'm.unidad_id')
            ->when(! $admin, fn ($query) => $query->where('p.activo', true))
            ->when(isset($data['producto_id']), fn ($query) => $query->where('m.producto_id', $data['producto_id']))
            ->latest('m.id')->paginate(25, $fields)->through($this->formatDate(...));
    }

    public function units(Request $request)
    {
        $data = $request->validate(['producto_id' => ['nullable', 'integer', 'min:1'], 'serie' => ['nullable', 'string', 'max:120'], 'disponible' => ['nullable', 'boolean']]);
        $admin = $request->user()->can('manage', Producto::class);
        $fields = ['u.id', 'u.producto_id', 'p.nombre', 'p.sku', 'u.serie', 'u.estado', 'u.registrado_en'];
        if ($admin) {
            $fields[] = 'u.costo_adquisicion';
        }

        return DB::table('unidades_producto as u')->join('productos as p', 'p.id', '=', 'u.producto_id')
            ->when(! $admin, fn ($query) => $query->where('p.activo', true)->where('u.estado', 'DISPONIBLE'))
            ->when($data['disponible'] ?? false, fn ($query) => $query->where('u.estado', 'DISPONIBLE'))
            ->when(isset($data['producto_id']), fn ($query) => $query->where('u.producto_id', $data['producto_id']))
            ->when(isset($data['serie']), fn ($query) => $query->where('u.serie', $data['serie']))
            ->latest('u.id')->paginate(25, $fields)->through($this->formatDate(...));
    }

    public function valuation()
    {
        $granel = Producto::where('requiere_serie', false)->selectRaw('COALESCE(SUM(stock_actual * costo_promedio), 0) AS valor')->value('valor');
        $series = UnidadProducto::where('estado', 'DISPONIBLE')->selectRaw('COALESCE(SUM(costo_adquisicion), 0) AS valor')->value('valor');

        return response()->json(['valor' => Inventario::redondear(bcadd((string) $granel, (string) $series, 6), 2)]);
    }

    private function formatDate(object $row): object
    {
        $row->registrado_en = Carbon::parse($row->registrado_en, 'UTC')->toISOString();

        return $row;
    }
}
