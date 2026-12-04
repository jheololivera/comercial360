<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClientesController extends Controller
{
    public function index(Request $request)
    {
        $datos = $request->validate(['q' => ['nullable', 'string', 'max:150']]);
        $q = $datos['q'] ?? '';
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q)).'%';

        return Cliente::query()->when($q !== '', fn ($query) => $query->where(fn ($fields) => $fields
            ->whereRaw("lower(nombre) LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("lower(documento) LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("lower(telefono) LIKE ? ESCAPE '!'", [$pattern])))
            ->orderBy('nombre')->orderBy('id')->paginate(20);
    }

    public function store(Request $request)
    {
        return response()->json(['data' => $this->guardar($request, new Cliente)], 201);
    }

    public function update(Request $request, Cliente $cliente)
    {
        return response()->json(['data' => $this->guardar($request, $cliente)]);
    }

    private function guardar(Request $request, Cliente $cliente): Cliente
    {
        if (is_string($request->documento)) {
            $request->merge(['documento' => mb_strtoupper(trim($request->documento))]);
        }
        $documento = Rule::unique('clientes', 'documento');
        if ($cliente->exists) {
            $documento->ignore($cliente);
        }
        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'documento' => ['nullable', 'string', 'max:60', $documento],
            'telefono' => ['nullable', 'string', 'max:60'],
            'correo' => ['nullable', 'email', 'max:254'],
            'direccion' => ['nullable', 'string', 'max:250'],
        ], ['documento.unique' => 'Ya existe un cliente con este documento. Búscalo antes de continuar.']);
        try {
            $cliente->fill($datos)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['documento' => 'Ya existe un cliente con este documento.']);
        }

        return $cliente;
    }
}
