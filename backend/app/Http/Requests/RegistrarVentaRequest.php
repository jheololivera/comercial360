<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarVentaRequest extends FormRequest
{
    public function rules(): array
    {
        $price = 'regex:/^\d{1,12}(?:\.\d{1,2})?$/';
        $efectivo = $this->input('pago.metodo') === 'EFECTIVO';

        return [
            'clave' => ['required', 'uuid'],
            'cliente_id' => ['nullable', 'integer', 'exists:clientes,id'],
            'moneda' => ['sometimes', Rule::in(['BOB', 'USD', 'EUR', 'PEN', 'BRL', 'ARS'])],
            'total' => ['missing'],
            'lineas' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'lineas.*' => ['required', 'array:producto_id,cantidad,precio_unitario,series'],
            'lineas.*.producto_id' => ['required', 'integer', 'distinct', 'exists:productos,id'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'lineas.*.precio_unitario' => ['required', $price],
            'lineas.*.series' => ['sometimes', 'array', 'list', 'max:1000'],
            'lineas.*.series.*' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/'],
            'pago' => ['required', 'array:metodo,recibido,confirmado,referencia'],
            'pago.metodo' => ['required', Rule::in(['EFECTIVO', 'QR'])],
            'pago.recibido' => $efectivo ? ['required', 'regex:/^\d{1,18}(?:\.\d{1,2})?$/'] : ['missing'],
            'pago.confirmado' => $efectivo ? ['missing'] : ['accepted'],
            'pago.referencia' => $efectivo ? ['missing'] : ['nullable', 'string', 'max:120'],
        ];
    }
}
