<?php

namespace App\Services;

use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\UnidadProducto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class Inventario
{
    public function __construct(private Auditoria $auditoria) {}

    public function bloquear(array $ids): Collection
    {
        return Producto::whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function validarSeries(Producto $producto, array $linea, bool $salida = false, bool $reingreso = false): void
    {
        $series = $linea['series'] ?? [];
        if ((! $producto->requiere_serie && $series !== [])
            || ($producto->requiere_serie && (count($series) !== (int) $linea['cantidad']
                || count(array_unique($series, SORT_STRING)) !== count($series)))) {
            $this->error($producto, 'Registra una serie distinta por unidad exclusivamente para productos serializados.');
        }

        if ($series !== []) {
            $units = UnidadProducto::where('producto_id', $producto->id)->whereIn('serie', $series);
            if ($reingreso) {
                $units->where('estado', '!=', 'BAJA');
            }
            if ($salida ? $units->where('estado', 'DISPONIBLE')->count() !== count($series) : $units->exists()) {
                $this->error($producto, match (true) {
                    $salida => 'Todas las series deben estar disponibles.',
                    $reingreso => 'Las series disponibles o vendidas no pueden reingresar mediante un ajuste.',
                    default => 'Una o más series ya están registradas.',
                });
            }
        }
    }

    public function operacion(array $lineas, string $tipo, string $motivo, int $usuario): string
    {
        $referencia = 'inventario:'.Str::uuid();
        DB::transaction(function () use ($lineas, $tipo, $motivo, $usuario, $referencia) {
            $productos = $this->bloquear(array_column($lineas, 'producto_id'));
            foreach ($lineas as $linea) {
                $producto = $productos->get((int) $linea['producto_id']);
                $antes = $producto->only(['stock_actual', 'costo_promedio']);
                if ($tipo === 'INVENTARIO_INICIAL' && ($producto->stock_actual !== 0
                    || MovimientoInventario::where('producto_id', $producto->id)->exists())) {
                    $this->error($producto, 'El inventario inicial solo se registra una vez y antes de cualquier movimiento.');
                }

                if ($tipo === 'AJUSTE_SALIDA') {
                    $this->salida($producto, $linea, $tipo, $motivo, $usuario, referencia: $referencia);
                } else {
                    $this->entrada($producto, $linea, $tipo, $motivo, $usuario, referencia: $referencia);
                }
                $this->auditoria->registrar('inventario', $tipo, 'producto', $producto->id, $usuario,
                    $antes, $producto->only(['stock_actual', 'costo_promedio']) + ['referencia' => $referencia],
                    motivo: $tipo === 'INVENTARIO_INICIAL' ? 'ALTA_INICIAL' : 'MOTIVO_EN_MOVIMIENTOS');
            }
        }, 3);

        return $referencia;
    }

    public function entrada(Producto $producto, array $linea, string $tipo, string $motivo, int $usuario, ?int $detalle = null, ?string $referencia = null): void
    {
        if (! $producto->activo && $tipo !== 'ANULACION_VENTA') {
            $this->error($producto, 'El producto está inactivo.');
        }

        $this->consistenciaSerial($producto);
        $reingreso = $tipo === 'AJUSTE_ENTRADA';
        $this->validarSeries($producto, $linea, reingreso: $reingreso);
        $cantidad = (int) $linea['cantidad'];
        $costo = (string) $linea['costo_unitario'];
        $antes = $producto->stock_actual;
        $costoAnterior = $producto->costo_promedio;
        if ($antes + $cantidad > 2147483647) {
            $this->error($producto, 'El stock excede el máximo admitido.');
        }

        if ($producto->requiere_serie) {
            $existentes = $reingreso ? UnidadProducto::where('producto_id', $producto->id)
                ->whereIn('serie', $linea['series'])->where('estado', 'BAJA')->lockForUpdate()->get()->keyBy('serie')
                : collect();
            foreach ($linea['series'] as $serie) {
                $unidad = $existentes->get($serie);
                if ($unidad) {
                    $unidad->update(['estado' => 'DISPONIBLE']);
                } else {
                    $unidad = UnidadProducto::create([
                        'producto_id' => $producto->id, 'detalle_compra_id' => $detalle,
                        'serie' => $serie, 'costo_adquisicion' => $costo, 'estado' => 'DISPONIBLE',
                    ]);
                }
                $this->movimiento($producto, 1, $tipo, $motivo, $usuario, $unidad->id, $detalle, $referencia);
            }
        } else {
            $valor = bcadd(bcmul($producto->costo_promedio, (string) $antes, 6), bcmul($costo, (string) $cantidad, 6), 6);
            $producto->costo_promedio = self::redondear(bcdiv($valor, (string) ($antes + $cantidad), 7), 6);
            $this->movimiento($producto, $cantidad, $tipo, $motivo, $usuario, null, $detalle, $referencia);
        }

        $producto->save();
        $this->registrarCosto($producto, $costoAnterior, $usuario, $tipo, $referencia ?? "detalle_compra:{$detalle}",
            $producto->requiere_serie ? $costo : null, $producto->requiere_serie ? $cantidad - $existentes->count() : 0);
    }

    public function salida(Producto $producto, array $linea, string $tipo, string $motivo, int $usuario, ?int $detalle = null, ?string $referencia = null, ?string $costoRestaurado = null): Collection
    {
        $this->consistenciaSerial($producto);
        $this->validarSeries($producto, $linea, true);
        $cantidad = (int) $linea['cantidad'];
        if ($producto->stock_actual < $cantidad) {
            $this->error($producto, 'La salida dejaría stock negativo.');
        }

        $unidades = collect();
        $costoAnterior = $producto->costo_promedio;
        if ($producto->requiere_serie) {
            $unidades = UnidadProducto::where('producto_id', $producto->id)
                ->whereIn('serie', $linea['series'])->orderBy('id')->lockForUpdate()->get();
            foreach ($unidades as $unidad) {
                $unidad->update(['estado' => $tipo === 'SALIDA_VENTA' ? 'VENDIDA' : 'BAJA']);
                $this->movimiento($producto, -1, $tipo, $motivo, $usuario, $unidad->id, $detalle, $referencia);
            }
        } else {
            $this->movimiento($producto, -$cantidad, $tipo, $motivo, $usuario, null, $detalle, $referencia);
            if ($producto->stock_actual === 0) {
                $producto->costo_promedio = '0';
            }
        }

        if ($costoRestaurado !== null) {
            $producto->costo_promedio = $costoRestaurado;
        }
        $producto->save();
        $this->registrarCosto($producto, $costoAnterior, $usuario, $tipo, $referencia ?? "detalle_compra:{$detalle}");

        return $unidades;
    }

    public function devolverVenta(Producto $producto, array $linea, array $ids, int $usuario, string $referencia): void
    {
        if (! $producto->requiere_serie) {
            $this->entrada($producto, $linea, 'ANULACION_VENTA', 'Anulación de venta', $usuario, referencia: $referencia);

            return;
        }

        $this->consistenciaSerial($producto);
        $unidades = UnidadProducto::where('producto_id', $producto->id)->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
        if ($unidades->count() !== $linea['cantidad'] || $unidades->contains(fn ($unidad) => $unidad->estado !== 'VENDIDA')
            || $producto->stock_actual + $unidades->count() > 2147483647) {
            $this->error($producto, 'No se pueden restaurar todas las unidades de la venta.');
        }
        foreach ($unidades as $unidad) {
            $unidad->update(['estado' => 'DISPONIBLE']);
            $this->movimiento($producto, 1, 'ANULACION_VENTA', 'Anulación de venta', $usuario, $unidad->id, null, $referencia);
        }
        $producto->save();
    }

    public static function redondear(string $valor, int $escala): string
    {
        return bcadd($valor, '0.'.str_repeat('0', $escala).'5', $escala);
    }

    private function registrarCosto(Producto $producto, string $anterior, int $usuario, string $tipo, string $referencia,
        ?string $costoSeries = null, int $seriesNuevas = 0): void
    {
        if (bccomp($anterior, $producto->costo_promedio, 6) !== 0 || $seriesNuevas > 0) {
            $datos = ['costo_promedio' => $producto->costo_promedio, 'referencia' => $referencia];
            if ($seriesNuevas > 0) {
                $datos += ['costo_unitario_series' => $costoSeries, 'unidades_nuevas' => $seriesNuevas];
            }
            $this->auditoria->registrar('inventario', 'COSTO_REGISTRADO', 'producto', $producto->id, $usuario,
                ['costo_promedio' => $anterior], $datos, $tipo);
        }
    }

    private function movimiento(Producto $producto, int $cantidad, string $tipo, string $motivo, int $usuario, ?int $unidad, ?int $detalle, ?string $referencia): void
    {
        MovimientoInventario::create([
            'producto_id' => $producto->id, 'unidad_id' => $unidad, 'usuario_id' => $usuario,
            'detalle_compra_id' => $detalle, 'tipo' => $tipo, 'cantidad' => $cantidad,
            'referencia' => $referencia ?? "detalle_compra:{$detalle}",
            'stock_anterior' => $producto->stock_actual, 'stock_posterior' => $producto->stock_actual + $cantidad,
            'motivo' => $motivo, 'registrado_en' => now(),
        ]);
        $producto->stock_actual += $cantidad;
    }

    private function consistenciaSerial(Producto $producto): void
    {
        if ($producto->requiere_serie && UnidadProducto::where('producto_id', $producto->id)
            ->where('estado', 'DISPONIBLE')->count() !== $producto->stock_actual) {
            $this->error($producto, 'Las unidades disponibles no coinciden con el stock registrado.');
        }
    }

    private function error(Producto $producto, string $reason): never
    {
        throw ValidationException::withMessages(['lineas' => "{$producto->sku}: {$reason}"]);
    }
}
