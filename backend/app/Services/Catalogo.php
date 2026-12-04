<?php

namespace App\Services;

use App\Models\Producto;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class Catalogo
{
    public function guardar(array $datos, ?Producto $producto = null): Producto
    {
        try {
            $producto ??= new Producto;
            if (array_key_exists('caracteristicas', $datos)) {
                $datos['caracteristicas'] = (object) ($datos['caracteristicas'] ?? []);
            }
            $producto->fill($datos)->save();

            return $producto->refresh();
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
