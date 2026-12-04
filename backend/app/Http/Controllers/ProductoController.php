<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductoRequest;
use App\Http\Resources\ProductoResource;
use App\Models\Producto;
use App\Services\Catalogo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProductoController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
            'marca_id' => ['nullable', 'integer', 'min:1'],
            'disponibilidad' => ['nullable', Rule::in(['disponible', 'bajo', 'agotado'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        $products = $this->visible($request);
        $term = $filters['q'] ?? '';
        if ($term !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';
            $products->where(function (Builder $query) use ($pattern, $term) {
                $query->whereRaw("lower(nombre) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("lower(sku) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("lower(modelo) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereHas('codigos', fn (Builder $codes) => $codes->where('codigo', $term));
            });
        }

        foreach (['categoria_id', 'marca_id'] as $field) {
            if (isset($filters[$field])) {
                $products->where($field, $filters[$field]);
            }
        }

        match ($filters['disponibilidad'] ?? null) {
            'disponible' => $products->where('stock_actual', '>', 0),
            'bajo' => $products->where('stock_actual', '>', 0)->whereColumn('stock_actual', '<=', 'stock_minimo'),
            'agotado' => $products->where('stock_actual', 0),
            default => null,
        };

        return ProductoResource::collection($products->orderBy('nombre')->orderBy('id')->paginate(20));
    }

    public function barcode(Request $request): ProductoResource
    {
        $data = $request->validate(['codigo' => ['required', 'string', 'max:100']]);
        $producto = $this->visible($request)
            ->whereHas('codigos', fn (Builder $query) => $query->where('codigo', $data['codigo']))
            ->firstOrFail();

        return new ProductoResource($producto);
    }

    public function show(Producto $producto): ProductoResource
    {
        Gate::authorize('view', $producto);

        return new ProductoResource($producto->load(['categoria', 'marca', 'codigos']));
    }

    public function store(SaveProductoRequest $request, Catalogo $catalogo): ProductoResource
    {
        return new ProductoResource($catalogo->guardar($request->validated())->load(['categoria', 'marca', 'codigos']));
    }

    public function update(SaveProductoRequest $request, Producto $producto, Catalogo $catalogo): ProductoResource
    {
        return new ProductoResource($catalogo->guardar($request->validated(), $producto)->load(['categoria', 'marca', 'codigos']));
    }

    public function addBarcode(Request $request, Producto $producto, Catalogo $catalogo)
    {
        $data = $request->validate(['codigo' => ['required', 'string', 'max:100']]);

        return response()->json(['data' => $catalogo->agregarCodigo($producto, $data['codigo'])], 201);
    }

    public function removeBarcode(Producto $producto, int $codigo)
    {
        abort_unless($producto->codigos()->whereKey($codigo)->delete(), 404);

        return response()->noContent();
    }

    private function visible(Request $request): Builder
    {
        return Producto::with(['categoria', 'marca', 'codigos'])
            ->when(! $request->user()->can('manage', Producto::class), fn (Builder $query) => $query->where('activo', true));
    }
}
