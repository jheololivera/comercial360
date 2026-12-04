<?php

namespace App\Http\Resources;

use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'sku', 'nombre', 'modelo', 'descripcion', 'precio_venta', 'precio_minimo', 'stock_actual', 'stock_minimo', 'requiere_serie', 'activo', 'created_at', 'updated_at']),
            'categoria' => $this->categoria->only(['id', 'nombre']),
            'marca' => $this->marca->only(['id', 'nombre']),
            'codigos' => $this->codigos->map->only(['id', 'codigo']),
            'caracteristicas' => $this->caracteristicas ?? (object) [],
            'costo_promedio' => $this->when($request->user()->can('manage', Producto::class), fn () => $this->costo_promedio),
        ];
    }
}
