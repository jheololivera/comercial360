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
            'moneda' => ['sometimes', Rule::in(['BOB'])],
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

    public function messages(): array
    {
        return [
            'moneda.in' => 'Las nuevas ventas se registran en BOB.',
            'cliente_id.exists' => 'El cliente seleccionado ya no está disponible.',
            'lineas.required' => 'Agrega al menos un producto a la venta.',
            'lineas.*.producto_id.exists' => 'Uno de los productos seleccionados ya no está disponible.',
            'lineas.*.cantidad.*' => 'Revisa la cantidad de cada producto.',
            'lineas.*.precio_unitario.*' => 'Ingresa un precio válido de hasta dos decimales.',
            'pago.recibido.required' => 'Ingresa el importe recibido en efectivo.',
            'pago.recibido.regex' => 'Ingresa un importe válido de hasta dos decimales.',
            'pago.confirmado.accepted' => 'Confirma que verificaste el cobro por QR.',
        ];
    }
}
