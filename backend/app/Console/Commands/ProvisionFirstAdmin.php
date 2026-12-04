<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\ManageUsers;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ProvisionFirstAdmin extends Command
{
    protected $signature = 'comercial360:primer-administrador';

    protected $description = 'Provisiona el administrador de una instalación nueva con contraseña ingresada de forma oculta.';

    public function handle(ManageUsers $usuarios): int
    {
        if (! $this->input->isInteractive() || DB::getDriverName() !== 'pgsql' || User::query()->exists()) {
            $this->error('Se requiere una consola interactiva y una instalación PostgreSQL migrada sin usuarios.');

            return self::FAILURE;
        }
        $datos = [
            'name' => trim((string) $this->ask('Nombre')),
            'email' => mb_strtolower(trim((string) $this->ask('Correo'))),
            'password' => $this->secret('Contraseña (16 a 72 bytes)', false),
            'password_confirmation' => $this->secret('Repite la contraseña', false),
        ];
        $validacion = Validator::make($datos, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'confirmed', function ($attribute, $value, $fail) {
                if (strlen($value) < 16 || strlen($value) > 72) {
                    $fail('Usa una contraseña entre 16 y 72 bytes.');
                }
            }],
        ]);
        if ($validacion->fails()) {
            $this->error('Verifica los datos y la coincidencia y longitud de la contraseña.');

            return self::FAILURE;
        }
        $creado = DB::transaction(function () use ($datos, $usuarios) {
            DB::select('SELECT pg_advisory_xact_lock(360, 1)');
            if (User::query()->exists()) {
                return false;
            }
            unset($datos['password_confirmation']);
            $usuarios->create($datos + ['role' => UserRole::Administrator, 'active' => true], null);

            return true;
        });
        if (! $creado) {
            $this->error('La instalación ya cuenta con usuarios.');

            return self::FAILURE;
        }

        $this->info('Administrador inicial aprovisionado.');

        return self::SUCCESS;
    }
}
