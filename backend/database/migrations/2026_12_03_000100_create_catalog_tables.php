<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['categorias', 'marcas'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                $table->string('nombre', 120);
                $table->string('nombre_normalizado', 255)->unique();
                if ($tableName === 'categorias') {
                    $table->text('descripcion')->nullable();
                }
                $table->boolean('activo')->default(true);
                $table->timestampsTz();
            });
        }

        Schema::create('productos', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 80)->unique();
            $table->string('nombre', 150);
            $table->string('modelo', 120)->nullable();
            $table->foreignId('categoria_id')->constrained('categorias')->restrictOnDelete();
            $table->foreignId('marca_id')->constrained('marcas')->restrictOnDelete();
            $table->text('descripcion')->nullable();
            $table->decimal('precio_venta', 14, 2);
            $table->decimal('precio_minimo', 14, 2);
            $table->decimal('costo_promedio', 18, 6)->default(0);
            $table->unsignedInteger('stock_actual')->default(0);
            $table->unsignedInteger('stock_minimo')->default(0);
            $table->boolean('requiere_serie')->default(false);
            $table->boolean('activo')->default(true);
            $table->jsonb('caracteristicas')->nullable();
            $table->timestampsTz();
            $table->index('categoria_id');
            $table->index('marca_id');
            $table->index(['activo', 'nombre', 'id']);
        });

        Schema::create('codigos_barras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->restrictOnDelete();
            $table->string('codigo', 100)->unique();
            $table->timestampsTz();
            $table->index('producto_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE productos ADD CONSTRAINT productos_precios_validos CHECK (precio_minimo >= 0 AND precio_venta >= precio_minimo AND costo_promedio >= 0)');
            DB::statement('ALTER TABLE productos ADD CONSTRAINT productos_stock_valido CHECK (stock_actual >= 0 AND stock_minimo >= 0)');
            DB::statement("ALTER TABLE productos ADD CONSTRAINT productos_caracteristicas_objeto CHECK (caracteristicas IS NULL OR jsonb_typeof(caracteristicas) = 'object')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('codigos_barras');
        Schema::dropIfExists('productos');
        Schema::dropIfExists('marcas');
        Schema::dropIfExists('categorias');
    }
};
