<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['ADMINISTRADOR', 'VENDEDOR'])->default('VENDEDOR');
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('session_version')->default(0);
            $table->index(['role', 'active']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX users_email_lower_unique ON users (lower(email))');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX users_email_lower_unique');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role', 'active']);
            $table->dropColumn(['role', 'active', 'session_version']);
        });
    }
};
