<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltroAuditoriaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'required_with:hasta', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'required_with:desde', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'modulo' => ['nullable', Rule::in(['acceso', 'usuarios', 'catalogo', 'compras', 'inventario', 'ventas', 'cobros', 'negocio'])],
            'accion' => ['nullable', 'string', 'max:40', 'regex:/^[A-Z_]+$/D'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
