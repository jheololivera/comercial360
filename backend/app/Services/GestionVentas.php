<?php

namespace App\Services;

use App\Models\Cliente;
use App\Models\ConfiguracionNegocio;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class GestionVentas
{
    public function __construct(private Inventario $inventario, private Auditoria $auditoria) {}

    public function vender(array $datos, User $actor): Venta
    {
        return DB::transaction(function () use ($datos, $actor) {
            $clave = strtolower($datos['clave']);
            $huella = hash('sha256', json_encode($datos, JSON_THROW_ON_ERROR));
            if (DB::getDriverName() === 'pgsql') {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["venta:{$actor->id}:{$clave}"]);
            }
            $previa = Venta::where('usuario_id', $actor->id)->where('clave', $clave)->first();
            if ($previa) {
                if (! hash_equals($previa->huella, $huella)) {
                    $this->error('clave', 'Esta confirmación ya se usó con otros datos. Consulta el historial.');
                }

                return $previa;
            }

            $productos = $this->inventario->bloquear(array_column($datos['lineas'], 'producto_id'));
            $subtotal = $total = '0.00';
            foreach ($datos['lineas'] as $linea) {
                $producto = $productos->get((int) $linea['producto_id']);
                if (! $producto?->activo || $producto->stock_actual < (int) $linea['cantidad']) {
                    $this->error('lineas', ($producto?->sku ?? 'Producto').': stock insuficiente o producto inactivo. Ajusta el carrito.');
                }
                $precio = (string) $linea['precio_unitario'];
                if (bccomp($precio, $producto->precio_minimo, 2) < 0 || bccomp($precio, $producto->precio_venta, 2) > 0) {
                    $this->error('lineas', "{$producto->sku}: el precio debe estar entre {$producto->precio_minimo} y {$producto->precio_venta}.");
                }
                $cantidad = (string) $linea['cantidad'];
                $subtotal = bcadd($subtotal, bcmul($producto->precio_venta, $cantidad, 2), 2);
                $total = bcadd($total, bcmul($precio, $cantidad, 2), 2);
            }

            $pago = $datos['pago'];
            $efectivo = $pago['metodo'] === 'EFECTIVO';
            $recibido = $efectivo ? (string) $pago['recibido'] : null;
            if ($efectivo && bccomp($recibido, $total, 2) < 0) {
                $this->error('pago.recibido', 'El efectivo recibido es insuficiente.');
            }
            if (! $efectivo && ! in_array($pago['confirmado'] ?? null, [true, 1, '1', 'yes', 'on', 'true'], true)) {
                $this->error('pago.confirmado', 'Confirma que recibiste el pago QR.');
            }

            $cliente = isset($datos['cliente_id']) ? Cliente::findOrFail($datos['cliente_id']) : null;
            $negocio = ConfiguracionNegocio::actual();
            if (isset($datos['moneda']) && $datos['moneda'] !== 'BOB') {
                $this->error('moneda', 'Las nuevas ventas se registran en BOB.');
            }
            if ($negocio['logo'] && ! str_starts_with($negocio['logo'], 'data:')) {
                $storage = Storage::disk(config('ventas.logo_disk'));
                $logo = $storage->get($negocio['logo']);
                abort_if($logo === null, 503, 'El logo anterior debe volver a cargarse en Negocio.');
                $negocio['logo'] = 'data:'.$negocio['logo_tipo'].';base64,'.base64_encode($logo);
            }
            unset($negocio['logo_tipo']);
            $venta = Venta::create([
                'cliente_id' => $cliente?->id, 'usuario_id' => $actor->id, 'vendedor' => $actor->name,
                'clave' => $clave, 'huella' => $huella, 'fecha' => now(), 'estado' => 'CONFIRMADA',
                'cliente_historico' => $cliente?->only(['nombre', 'documento', 'telefono', 'correo', 'direccion']) ?? ['nombre' => 'Consumidor final'],
                'negocio_historico' => $negocio, 'subtotal' => $subtotal,
                'descuento' => bcsub($subtotal, $total, 2), 'total' => $total,
            ]);
            $venta->update(['numero' => 'V-'.str_pad((string) $venta->id, 8, '0', STR_PAD_LEFT)]);
            foreach ($datos['lineas'] as $linea) {
                $producto = $productos->get((int) $linea['producto_id']);
                $costo = $producto->requiere_serie ? null : $producto->costo_promedio;
                $unidades = $this->inventario->salida($producto, $linea, 'SALIDA_VENTA', 'Venta confirmada', $actor->id, referencia: $venta->numero);
                $costoTotal = $costo === null
                    ? $unidades->reduce(fn ($sum, $unidad) => bcadd($sum, $unidad->costo_adquisicion, 6), '0.000000')
                    : bcmul($costo, (string) $linea['cantidad'], 6);
                $detalle = $venta->detalles()->create([
                    ...$producto->only(['sku', 'nombre', 'modelo']), 'producto_id' => $producto->id,
                    'cantidad' => $linea['cantidad'], 'precio_lista' => $producto->precio_venta,
                    'precio_unitario' => $linea['precio_unitario'], 'costo_unitario' => $costo, 'costo_total' => $costoTotal,
                    'subtotal' => bcmul((string) $linea['precio_unitario'], (string) $linea['cantidad'], 2),
                ]);
                foreach ($unidades as $unidad) {
                    $detalle->unidades()->create(['unidad_id' => $unidad->id, ...$unidad->only(['serie', 'costo_adquisicion'])]);
                }
            }

            $venta->pagos()->create([
                'metodo' => $pago['metodo'], 'importe' => $total, 'recibido' => $recibido,
                'cambio' => $efectivo ? bcsub($recibido, $total, 2) : null,
                'referencia' => $efectivo ? null : ($pago['referencia'] ?? null), 'registrado_en' => now(),
            ]);
            $this->auditoria->registrar('ventas', 'VENTA_CONFIRMADA', 'venta', $venta->id, $actor->id,
                despues: $venta->only(['estado', 'total']) + ['moneda' => 'BOB', 'metodo' => $pago['metodo']]);

            return $venta;
        }, 3);
    }

    public function anular(int $id, User $actor, string $motivo): Venta
    {
        return DB::transaction(function () use ($id, $actor, $motivo) {
            $venta = Venta::lockForUpdate()->findOrFail($id);
            if ($venta->estado !== 'CONFIRMADA') {
                $this->error('venta', 'La venta ya está anulada.');
            }
            $detalles = $venta->detalles()->with('unidades')->get();
            $productos = $this->inventario->bloquear($detalles->pluck('producto_id')->all());
            foreach ($detalles as $detalle) {
                $this->inventario->devolverVenta($productos->get($detalle->producto_id), [
                    'cantidad' => $detalle->cantidad, 'costo_unitario' => $detalle->costo_unitario,
                ], $detalle->unidades->pluck('unidad_id')->all(), $actor->id, $venta->numero);
            }
            $venta->update([
                'estado' => 'ANULADA', 'anulado_por' => $actor->id, 'anulado_en' => now(),
                'motivo_anulacion' => $motivo, 'importe_revertido' => $venta->total,
            ]);
            $this->auditoria->registrar('ventas', 'VENTA_ANULADA', 'venta', $venta->id, $actor->id,
                ['estado' => 'CONFIRMADA'], $venta->only(['estado', 'importe_revertido']) + ['moneda' => $venta->negocio_historico['moneda']], 'MOTIVO_EN_VENTA');

            return $venta;
        }, 3);
    }

    public function reembolsar(int $id, User $actor, string $metodo): Venta
    {
        return DB::transaction(function () use ($id, $actor, $metodo) {
            $venta = Venta::lockForUpdate()->findOrFail($id);
            if ($venta->estado !== 'ANULADA' || $venta->reembolsado_en || bccomp($venta->total, '0', 2) === 0) {
                $this->error('venta', 'La venta no tiene un reembolso pendiente.');
            }
            $venta->update([
                'metodo_reembolso' => $metodo, 'importe_reembolsado' => $venta->total,
                'reembolsado_por' => $actor->id, 'reembolsado_en' => now(),
            ]);
            $this->auditoria->registrar('cobros', 'REEMBOLSO_CONFIRMADO', 'venta', $venta->id, $actor->id,
                ['reembolsado' => false], $venta->only(['importe_reembolsado', 'metodo_reembolso']) + ['moneda' => $venta->negocio_historico['moneda']]);

            return $venta;
        }, 3);
    }

    private function error(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
