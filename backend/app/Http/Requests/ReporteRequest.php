<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReporteRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'periodo' => ['nullable', Rule::in(['hoy', 'ayer', 'semana', 'mes', 'anterior', 'personalizado'])],
            'desde' => ['required_with:hasta', 'required_if:periodo,personalizado', 'nullable', 'date_format:Y-m-d'],
            'hasta' => ['required_with:desde', 'required_if:periodo,personalizado', 'nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'vendedor' => ['nullable', 'string', 'max:150'],
            'cliente' => ['nullable', 'string', 'max:150'],
            'producto' => ['nullable', 'string', 'max:150'],
            'categoria_id' => ['nullable', 'integer', 'min:1'],
            'marca_id' => ['nullable', 'integer', 'min:1'],
            'metodo' => ['nullable', Rule::in(['EFECTIVO', 'QR'])],
            'estado' => ['nullable', Rule::in(['CONFIRMADA', 'ANULADA'])],
            'grupo' => ['nullable', Rule::in(['producto', 'categoria', 'marca', 'vendedor', 'periodo', 'venta'])],
            'disponibilidad' => ['nullable', Rule::in(['bajo', 'agotado', 'sin_ventas', 'rotacion'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
