<?php

namespace App\Http\Controllers;

use App\Models\Compra;
use App\Models\Proveedor;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProveedoresController extends Controller
{
    public function index()
    {
        return response()->json(['data' => Proveedor::orderBy('nombre')->get()]);
    }

    public function options()
    {
        return response()->json(['data' => Proveedor::where('activo', true)->orderBy('nombre')->get(['id', 'nombre'])]);
    }

    public function store(Request $request)
    {
        return response()->json(['data' => Proveedor::create($this->datos($request))], 201);
    }

    public function update(Request $request, Proveedor $proveedor)
    {
        $proveedor->update($this->datos($request));

        return response()->json(['data' => $proveedor]);
    }

    public function destroy(Proveedor $proveedor)
    {
        try {
            $deleted = Proveedor::whereKey($proveedor->id)
                ->whereNotIn('id', Compra::select('proveedor_id'))->delete();
        } catch (QueryException $error) {
            if ((string) $error->getCode() !== '23503') {
                throw $error;
            }
            $deleted = 0;
        }
        if (! $deleted) {
            throw ValidationException::withMessages(['proveedor' => 'El proveedor está asociado a compras. Puedes desactivarlo.']);
        }

        return response()->noContent();
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'documento' => ['nullable', 'string', 'max:60'],
            'contacto' => ['nullable', 'string', 'max:120'],
            'telefono' => ['nullable', 'string', 'max:60'],
            'direccion' => ['nullable', 'string', 'max:250'],
            'correo' => ['nullable', 'email', 'max:254'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'activo' => ['required', 'boolean'],
        ]);
    }
}
