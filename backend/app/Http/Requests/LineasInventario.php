<?php

namespace App\Http\Requests;

final class LineasInventario
{
    public const COSTO = ['required', 'regex:/^\d{1,10}(?:\.\d{1,6})?$/'];

    public static function reglas(bool $costos, bool $salida = false): array
    {
        return [
            'lineas' => ['required', 'array', 'list', 'min:1', 'max:200'],
            'lineas.*' => ['required', 'array:producto_id,cantidad,series,costo_unitario'],
            'lineas.*.producto_id' => ['required', 'integer', 'distinct', 'exists:productos,id'],
            'lineas.*.cantidad' => ['required', 'integer', 'min:1', 'max:100000'],
            'lineas.*.series' => ['sometimes', 'array', 'list', 'max:1000'],
            'lineas.*.series.*' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1F\x7F]/'],
            'lineas.*.costo_unitario' => $salida ? ['missing'] : ($costos ? self::COSTO : ['missing']),
        ];
    }
}
