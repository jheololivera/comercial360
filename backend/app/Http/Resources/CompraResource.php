<?php

namespace App\Http\Resources;

use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class CompraResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = $request->user()->can('manage', Producto::class);
        $editable = $this->estado === 'BORRADOR' && ($admin || $this->total === null);

        return [
            ...$this->only(['id', 'proveedor_id', 'usuario_id', 'fecha', 'estado', 'confirmado_en', 'anulado_en']),
            'editable' => $editable,
            'proveedor' => $this->proveedor->nombre,
            'comprobante' => $this->when($admin || $editable, $this->comprobante),
            'observaciones' => $this->when($admin || $editable, $this->observaciones),
            'motivo_anulacion' => $this->when($admin, $this->motivo_anulacion),
            'total' => $this->when($admin, $this->total),
            'lineas' => $this->whenLoaded('detalles', fn () => $this->detalles->map(fn ($linea) => [
                ...Arr::only($linea->getAttributes(), ['producto_id', 'cantidad']),
                'nombre' => $linea->producto->nombre,
                'sku' => $linea->producto->sku,
                'requiere_serie' => $linea->producto->requiere_serie,
                'series' => $linea->series,
                ...($admin ? $linea->only(['costo_unitario', 'subtotal']) : []),
            ])),
        ];
    }
}
