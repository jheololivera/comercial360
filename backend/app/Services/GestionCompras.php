<?php

namespace App\Services;

use App\Models\Compra;
use App\Models\MovimientoInventario;
use App\Models\Proveedor;
use App\Models\UnidadProducto;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GestionCompras
{
    public function __construct(private Inventario $inventario, private Auditoria $auditoria) {}

    public function guardar(array $datos, int $usuario, ?int $id, bool $administrador): Compra
    {
        return DB::transaction(function () use ($datos, $usuario, $id, $administrador) {
            $compra = $id ? Compra::lockForUpdate()->findOrFail($id) : new Compra(['usuario_id' => $usuario]);
            abort_unless($administrador || $compra->usuario_id === $usuario, 403);
            $this->exigirEstado($compra, 'BORRADOR');
            if (! $administrador && $compra->total !== null) {
                throw ValidationException::withMessages(['compra' => 'La recepción ya está en revisión del administrador.']);
            }
            $this->proveedorActivo($datos['proveedor_id']);
            $productos = $this->inventario->bloquear(array_column($datos['lineas'], 'producto_id'));

            $costosAnteriores = $administrador && $compra->exists
                ? $compra->detalles()->pluck('costo_unitario', 'producto_id')->all() : [];
            $costos = [];
            $compra->fill(Arr::only($datos, ['proveedor_id', 'fecha', 'comprobante', 'observaciones']));
            $compra->save();
            $compra->detalles()->delete();
            $total = '0.00';
            foreach ($datos['lineas'] as $linea) {
                $producto = $productos->get((int) $linea['producto_id']);
                if (! $producto->activo) {
                    throw ValidationException::withMessages(['lineas' => 'La compra contiene un producto inactivo.']);
                }
                $this->inventario->validarSeries($producto, $linea);
                $costo = $administrador ? (string) $linea['costo_unitario'] : null;
                $subtotal = $costo === null ? null : Inventario::redondear(bcmul($costo, (string) $linea['cantidad'], 6), 2);
                $compra->detalles()->create([
                    'producto_id' => $producto->id, 'cantidad' => $linea['cantidad'], 'series' => $linea['series'] ?? [],
                    'costo_unitario' => $costo, 'subtotal' => $subtotal,
                ]);
                if ($subtotal !== null) {
                    $total = bcadd($total, $subtotal, 2);
                    $costos[$producto->id] = bcadd($costo, '0', 6);
                }
            }
            $compra->update(['total' => $administrador ? $total : null]);
            ksort($costosAnteriores);
            ksort($costos);
            if ($administrador && $costosAnteriores !== $costos) {
                $this->auditoria->registrar('compras', 'COSTO_REVISADO', 'compra', $compra->id, $usuario,
                    ['costos_unitarios' => $costosAnteriores], ['costos_unitarios' => $costos]);
            }

            return $compra;
        }, 3);
    }

    public function confirmar(int $id, int $usuario): Compra
    {
        return DB::transaction(function () use ($id, $usuario) {
            $compra = Compra::lockForUpdate()->findOrFail($id);
            $this->exigirEstado($compra, 'BORRADOR');
            $this->proveedorActivo($compra->proveedor_id);
            $detalles = $compra->detalles()->orderBy('producto_id')->get();
            if ($compra->total === null || $detalles->isEmpty() || $detalles->contains(fn ($detalle) => $detalle->costo_unitario === null)) {
                throw ValidationException::withMessages(['compra' => 'Completa los costos de todas las líneas antes de confirmar.']);
            }
            $productos = $this->inventario->bloquear($detalles->pluck('producto_id')->all());

            foreach ($detalles as $detalle) {
                $producto = $productos->get($detalle->producto_id);
                $detalle->update(['costo_anterior' => $producto->costo_promedio]);
                $this->inventario->entrada($producto, $detalle->only(['cantidad', 'series', 'costo_unitario']),
                    'ENTRADA_COMPRA', "Confirmación de compra #{$compra->id}", $usuario, $detalle->id);
            }
            $compra->update(['estado' => 'CONFIRMADA', 'confirmado_por' => $usuario, 'confirmado_en' => now()]);
            $this->auditoria->registrar('compras', 'COMPRA_CONFIRMADA', 'compra', $compra->id, $usuario,
                ['estado' => 'BORRADOR'], $compra->only(['estado', 'total']));

            return $compra;
        }, 3);
    }

    public function anular(int $id, int $usuario, string $motivo): Compra
    {
        return DB::transaction(function () use ($id, $usuario, $motivo) {
            $compra = Compra::lockForUpdate()->findOrFail($id);
            $this->exigirEstado($compra, 'CONFIRMADA');
            $detalles = $compra->detalles()->orderBy('producto_id')->get();
            $productos = $this->inventario->bloquear($detalles->pluck('producto_id')->all());

            foreach ($detalles as $detalle) {
                $producto = $productos->get($detalle->producto_id);
                if ($producto->requiere_serie && UnidadProducto::where('detalle_compra_id', $detalle->id)
                    ->where('estado', 'DISPONIBLE')->count() !== $detalle->cantidad) {
                    throw ValidationException::withMessages(['compra' => "{$producto->sku}: hay unidades de esta compra que ya no están disponibles."]);
                }

                $ultimo = MovimientoInventario::where('producto_id', $producto->id)->latest('id')->first();
                if (! $ultimo || $ultimo->tipo !== 'ENTRADA_COMPRA' || $ultimo->detalle_compra_id !== $detalle->id) {
                    throw ValidationException::withMessages(['compra' => "{$producto->sku}: existen movimientos posteriores que impiden revertir la compra."]);
                }

                $this->inventario->salida($producto, $detalle->only(['cantidad', 'series']),
                    'ANULACION_COMPRA', $motivo, $usuario, $detalle->id, costoRestaurado: $detalle->costo_anterior);
            }

            $compra->update([
                'estado' => 'ANULADA', 'anulado_por' => $usuario, 'anulado_en' => now(), 'motivo_anulacion' => $motivo,
            ]);
            $this->auditoria->registrar('compras', 'COMPRA_ANULADA', 'compra', $compra->id, $usuario,
                ['estado' => 'CONFIRMADA'], $compra->only(['estado', 'total']), 'MOTIVO_EN_COMPRA');

            return $compra;
        }, 3);
    }

    private function exigirEstado(Compra $compra, string $estado): void
    {
        if ($compra->estado !== $estado) {
            throw ValidationException::withMessages(['compra' => "La compra debe estar en estado {$estado}."]);
        }
    }

    private function proveedorActivo(int $id): void
    {
        if (! Proveedor::whereKey($id)->lockForUpdate()->firstOrFail()->activo) {
            throw ValidationException::withMessages(['proveedor_id' => 'El proveedor está inactivo.']);
        }
    }
}
