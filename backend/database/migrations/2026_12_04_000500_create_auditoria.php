<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('modulo', 30);
            $table->string('accion', 40);
            $table->string('entidad', 40);
            $table->string('entidad_id', 90)->nullable();
            $table->jsonb('antes')->nullable();
            $table->jsonb('despues')->nullable();
            $table->string('motivo', 120)->nullable();
            $table->uuid('solicitud_id')->index();
            $table->timestampTz('fecha');
            $table->index(['fecha', 'id']);
            $table->index(['usuario_id', 'fecha']);
            $table->index(['modulo', 'fecha']);
            $table->index(['accion', 'fecha']);
            $table->index(['entidad', 'entidad_id']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                CREATE FUNCTION impedir_mutacion_auditoria() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'La auditoría es inmutable';
                END;
                $$;
                CREATE TRIGGER auditoria_inmutable BEFORE UPDATE OR DELETE OR TRUNCATE ON auditoria
                FOR EACH STATEMENT EXECUTE FUNCTION impedir_mutacion_auditoria();
                SQL);
        } else {
            foreach (['UPDATE', 'DELETE'] as $operacion) {
                DB::unprepared("CREATE TRIGGER auditoria_inmutable_{$operacion} BEFORE {$operacion} ON auditoria
                    BEGIN SELECT RAISE(ABORT, 'La auditoría es inmutable'); END");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('auditoria');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION impedir_mutacion_auditoria()');
        }
    }
};
