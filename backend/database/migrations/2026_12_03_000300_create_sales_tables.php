<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('documento', 60)->nullable()->unique();
            $table->string('telefono', 60)->nullable();
            $table->string('correo', 254)->nullable();
            $table->string('direccion', 250)->nullable();
            $table->timestampsTz();
            $table->index('nombre');
        });

        Schema::create('configuracion_negocio', function (Blueprint $table) {
            $table->id();
            $table->jsonb('datos');
        });

        Schema::create('ventas', function (Blueprint $table) {
            $table->id();
            $table->string('numero', 32)->nullable()->unique();
            $table->foreignId('cliente_id')->nullable()->constrained('clientes')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->string('vendedor', 150);
            $table->uuid('clave');
            $table->string('huella', 64);
            $table->jsonb('cliente_historico');
            $table->jsonb('negocio_historico');
            $table->timestampTz('fecha');
            $table->decimal('subtotal', 20, 2);
            $table->decimal('descuento', 20, 2);
            $table->decimal('total', 20, 2);
            $table->enum('estado', ['CONFIRMADA', 'ANULADA'])->default('CONFIRMADA');
            $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('anulado_en')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->decimal('importe_revertido', 20, 2)->nullable();
            $table->enum('metodo_reembolso', ['EFECTIVO', 'QR'])->nullable();
            $table->decimal('importe_reembolsado', 20, 2)->nullable();
            $table->foreignId('reembolsado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('reembolsado_en')->nullable();
            $table->unique(['usuario_id', 'clave']);
            $table->index(['usuario_id', 'fecha']);
            $table->index(['estado', 'fecha']);
        });

        Schema::create('detalle_ventas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->string('sku', 80);
            $table->string('nombre', 150);
            $table->string('modelo', 120)->nullable();
            $table->unsignedInteger('cantidad');
            $table->decimal('precio_lista', 14, 2);
            $table->decimal('precio_unitario', 14, 2);
            $table->decimal('costo_unitario', 18, 6)->nullable();
            $table->decimal('costo_total', 26, 6);
            $table->decimal('subtotal', 20, 2);
            $table->unique(['venta_id', 'producto_id']);
        });

        Schema::create('detalle_venta_unidades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('detalle_venta_id')->constrained('detalle_ventas')->restrictOnDelete();
            $table->foreignId('unidad_id')->constrained('unidades_producto')->restrictOnDelete();
            $table->string('serie', 120);
            $table->decimal('costo_adquisicion', 18, 6);
            $table->unique(['detalle_venta_id', 'unidad_id']);
            $table->index('unidad_id');
        });

        Schema::create('pagos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete()->unique();
            $table->enum('metodo', ['EFECTIVO', 'QR']);
            $table->decimal('importe', 20, 2);
            $table->decimal('recibido', 20, 2)->nullable();
            $table->decimal('cambio', 20, 2)->nullable();
            $table->string('referencia', 120)->nullable();
            $table->timestampTz('registrado_en');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ventas ADD CHECK (subtotal >= 0 AND descuento >= 0 AND total >= 0 AND subtotal - descuento = total AND (importe_revertido IS NULL OR importe_revertido = total) AND (importe_reembolsado IS NULL OR importe_reembolsado = total))');
            DB::statement("ALTER TABLE pagos ADD CHECK (importe >= 0 AND ((metodo = 'EFECTIVO' AND recibido IS NOT NULL AND cambio IS NOT NULL AND cambio >= 0 AND recibido - cambio = importe) OR (metodo = 'QR' AND recibido IS NULL AND cambio IS NULL)))");
            DB::statement('ALTER TABLE detalle_ventas ADD CHECK (cantidad > 0 AND precio_unitario >= 0 AND precio_lista >= precio_unitario AND subtotal = cantidad * precio_unitario AND costo_total >= 0)');
            DB::statement('ALTER TABLE configuracion_negocio ADD CHECK (id = 1)');
        }
    }

    public function down(): void
    {
        foreach (['pagos', 'detalle_venta_unidades', 'detalle_ventas', 'ventas', 'configuracion_negocio', 'clientes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
