<?php

namespace App\Http\Resources;

use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VentaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $admin = $request->user()->can('manage', Venta::class);

        return [
            ...$this->only(['id', 'numero', 'vendedor', 'estado', 'subtotal', 'descuento', 'total', 'anulado_en', 'importe_revertido',
                'metodo_reembolso', 'importe_reembolsado', 'reembolsado_en']),
            'fecha' => $this->fecha->toISOString(),
            'cliente' => $this->cliente_historico,
            'moneda' => $this->negocio_historico['moneda'],
            'ancho' => $this->negocio_historico['ancho'],
            'motivo_anulacion' => $this->when($admin, $this->motivo_anulacion),
            'pago' => $this->pagos->first()?->only(['metodo', 'importe', 'recibido', 'cambio', 'referencia']),
            'lineas' => $this->whenLoaded('detalles', fn () => $this->detalles->map(fn ($linea) => [
                ...$linea->only(['sku', 'nombre', 'modelo', 'cantidad', 'precio_lista', 'precio_unitario', 'subtotal']),
                'series' => $linea->unidades->pluck('serie'),
                ...($admin ? [
                    ...$linea->only(['costo_unitario', 'costo_total']),
                    'costos_seriales' => $linea->unidades->map->only(['serie', 'costo_adquisicion']),
                ] : []),
            ])),
            'ganancia_bruta' => $this->when($admin && $this->relationLoaded('detalles'), fn () => $this->estado === 'ANULADA' ? '0.00' :
                bcsub($this->total, $this->detalles->reduce(fn ($sum, $detail) => bcadd($sum, $detail->costo_total, 6), '0.000000'), 6)),
        ];
    }
}
