<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDICES = [
        'ventas' => ['fecha', 'anulado_en', 'reembolsado_en'],
        'pagos' => ['registrado_en'],
        'compras' => ['fecha', 'anulado_en'],
        'movimientos_inventario' => ['registrado_en'],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $table) use ($columnas) {
                foreach ($columnas as $columna) {
                    $table->index($columna);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $tabla => $columnas) {
            Schema::table($tabla, function (Blueprint $table) use ($columnas) {
                foreach ($columnas as $columna) {
                    $table->dropIndex([$columna]);
                }
            });
        }
    }
};
