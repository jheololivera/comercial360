<?php

namespace App\Services;

use App\Models\MovimientoInventario;
use App\Models\Producto;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Catalogo
{
    public function __construct(private Auditoria $auditoria) {}

    public function guardar(array $datos, ?Producto $producto = null): Producto
    {
        try {
            return DB::transaction(function () use ($datos, $producto) {
                $producto = $producto ? Producto::lockForUpdate()->findOrFail($producto->id) : new Producto;
                $campos = ['precio_venta', 'precio_minimo'];
                $antes = $producto->exists ? $producto->only($campos) : [];
                if (array_key_exists('caracteristicas', $datos)) {
                    $datos['caracteristicas'] = (object) ($datos['caracteristicas'] ?? []);
                }
                $producto->fill($datos);
                if ($producto->exists && $producto->isDirty('requiere_serie')
                    && ($producto->stock_actual > 0 || MovimientoInventario::where('producto_id', $producto->id)->exists())) {
                    throw ValidationException::withMessages(['requiere_serie' => 'El control de series no se puede cambiar después de registrar inventario.']);
                }
                $producto->save();
                $despues = $producto->refresh()->only($campos);
                if ($antes !== $despues) {
                    $this->auditoria->registrar('catalogo', 'PRECIO_REGISTRADO', 'producto', $producto->id,
                        request()->user()?->id, $antes, $despues);
                }

                return $producto;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['sku' => 'El SKU ya está registrado.']);
        }
    }

    public function agregarCodigo(Producto $producto, string $codigo): array
    {
        try {
            return $producto->codigos()->create(['codigo' => $codigo])->only(['id', 'codigo']);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['codigo' => 'Este código de barras ya está registrado.']);
        }
    }
}
