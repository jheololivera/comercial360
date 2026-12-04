<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('proveedores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 150);
            $table->string('documento', 60)->nullable();
            $table->string('contacto', 120)->nullable();
            $table->string('telefono', 60)->nullable();
            $table->string('direccion', 250)->nullable();
            $table->string('correo', 254)->nullable();
            $table->text('observaciones')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestampsTz();
        });

        Schema::create('compras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('proveedor_id')->constrained('proveedores')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('confirmado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('anulado_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->date('fecha');
            $table->string('comprobante', 120)->nullable();
            $table->text('observaciones')->nullable();
            $table->enum('estado', ['BORRADOR', 'CONFIRMADA', 'ANULADA'])->default('BORRADOR');
            $table->decimal('total', 20, 2)->nullable();
            $table->timestampTz('confirmado_en')->nullable();
            $table->timestampTz('anulado_en')->nullable();
            $table->text('motivo_anulacion')->nullable();
            $table->timestampsTz();
            $table->index(['proveedor_id', 'fecha']);
            $table->index(['usuario_id', 'estado']);
        });

        Schema::create('detalle_compras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compra_id')->constrained('compras')->restrictOnDelete();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->unsignedInteger('cantidad');
            $table->decimal('costo_unitario', 18, 6)->nullable();
            $table->decimal('subtotal', 20, 2)->nullable();
            $table->decimal('costo_anterior', 18, 6)->nullable();
            $table->jsonb('series')->nullable();
            $table->unique(['compra_id', 'producto_id']);
            $table->index('producto_id');
        });

        Schema::create('unidades_producto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('detalle_compra_id')->nullable()->constrained('detalle_compras')->restrictOnDelete();
            $table->string('serie', 120);
            $table->decimal('costo_adquisicion', 18, 6);
            $table->enum('estado', ['DISPONIBLE', 'VENDIDA', 'BAJA'])->default('DISPONIBLE');
            $table->timestampTz('registrado_en')->useCurrent();
            $table->unique(['producto_id', 'serie']);
            $table->index(['producto_id', 'estado']);
            $table->index('detalle_compra_id');
        });

        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->foreignId('unidad_id')->nullable()->constrained('unidades_producto')->restrictOnDelete();
            $table->foreignId('usuario_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('detalle_compra_id')->nullable()->constrained('detalle_compras')->restrictOnDelete();
            $table->string('tipo', 40);
            $table->integer('cantidad');
            $table->unsignedInteger('stock_anterior');
            $table->unsignedInteger('stock_posterior');
            $table->text('motivo');
            $table->timestampTz('registrado_en')->useCurrent();
            $table->index(['producto_id', 'id']);
            $table->index('detalle_compra_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE detalle_compras ADD CONSTRAINT detalle_compra_valido CHECK (cantidad > 0 AND costo_unitario >= 0 AND subtotal >= 0)');
            DB::statement('ALTER TABLE unidades_producto ADD CONSTRAINT unidad_costo_valido CHECK (costo_adquisicion >= 0)');
            DB::statement('ALTER TABLE movimientos_inventario ADD CONSTRAINT movimiento_stock_valido CHECK (stock_anterior >= 0 AND stock_posterior >= 0 AND cantidad <> 0 AND stock_posterior::bigint = stock_anterior::bigint + cantidad AND (unidad_id IS NULL OR cantidad IN (-1, 1)))');
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION proteger_movimiento_inventario() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Los movimientos de inventario son inmutables.';
                END;
                $$;
                CREATE TRIGGER movimiento_inmutable BEFORE UPDATE OR DELETE ON movimientos_inventario
                FOR EACH ROW EXECUTE FUNCTION proteger_movimiento_inventario();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('movimientos_inventario');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION proteger_movimiento_inventario()');
        }
        Schema::dropIfExists('unidades_producto');
        Schema::dropIfExists('detalle_compras');
        Schema::dropIfExists('compras');
        Schema::dropIfExists('proveedores');
    }
};
