<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaxonomiaController extends Controller
{
    public function index(Request $request, string $tipo)
    {
        $model = $this->model($tipo);

        return response()->json([
            'data' => $model::query()
                ->when(! $request->user()->can('manage', Producto::class), fn ($query) => $query
                    ->where(fn ($query) => $query->where('activo', true)
                        ->orWhereHas('productos', fn ($query) => $query->where('activo', true))))
                ->orderBy('nombre')->get(),
        ]);
    }

    public function store(Request $request, string $tipo)
    {
        return response()->json(['data' => $this->write($request, $tipo)], 201);
    }

    public function update(Request $request, string $tipo, int $id)
    {
        return response()->json(['data' => $this->write($request, $tipo, $id)]);
    }

    public function destroy(string $tipo, int $id)
    {
        $item = $this->model($tipo)::findOrFail($id);

        try {
            $deleted = $item->newQuery()->whereKey($id)->whereDoesntHave('productos')->delete();
        } catch (QueryException $error) {
            if ((string) $error->getCode() !== '23503') {
                throw $error;
            }
            $deleted = 0;
        }

        if (! $deleted) {
            throw ValidationException::withMessages(['nombre' => 'No se puede eliminar un registro asociado a productos.']);
        }

        return response()->noContent();
    }

    private function write(Request $request, string $tipo, ?int $id = null): Categoria|Marca
    {
        $model = $this->model($tipo);
        $item = $id ? $model::findOrFail($id) : new $model;
        $rules = ['nombre' => ['required', 'string', 'max:120'], 'activo' => ['required', 'boolean']];
        if ($tipo === 'categorias') {
            $rules['descripcion'] = ['nullable', 'string', 'max:1000'];
        }

        $data = $request->validate($rules);
        $data['nombre_normalizado'] = mb_strtolower(trim($data['nombre']));
        $unique = Rule::unique($item->getTable(), 'nombre_normalizado');
        Validator::make($data, ['nombre_normalizado' => [$id ? $unique->ignore($item) : $unique]], [
            'nombre_normalizado.unique' => 'Este nombre ya está registrado.',
        ])->validate();

        try {
            $item->fill($data)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => 'Este nombre ya está registrado.']);
        }

        return $item;
    }

    private function model(string $tipo): string
    {
        return $tipo === 'categorias' ? Categoria::class : Marca::class;
    }
}
