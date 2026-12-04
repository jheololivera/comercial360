<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProvisionLocalUsers extends Command
{
    protected $signature = 'comercial360:usuarios-locales';

    protected $description = 'Crea dos cuentas de desarrollo con contraseñas aleatorias';

    public function handle(): int
    {
        $connection = DB::connection();

        if (! app()->environment('local') || $connection->getDriverName() !== 'pgsql'
            || $connection->getDatabaseName() !== 'comercial360'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->error('Este comando requiere una base PostgreSQL comercial360 local.');

            return self::FAILURE;
        }

        $accounts = [
            ['Administrador local', 'admin@comercial360.test', UserRole::Administrator],
            ['Vendedor local', 'vendedor@comercial360.test', UserRole::Seller],
        ];

        $created = DB::transaction(function () use ($accounts) {
            $credentials = [];

            foreach ($accounts as [$name, $email, $role]) {
                if (User::where('email', $email)->exists()) {
                    continue;
                }

                $password = bin2hex(random_bytes(12));
                User::create(compact('name', 'email', 'role', 'password') + ['active' => true]);
                $credentials[] = [$email, $password];
            }

            return $credentials;
        });

        if ($created === []) {
            $this->info('Las cuentas ya existen.');

            return self::SUCCESS;
        }

        $this->table(['Correo de prueba', 'Contraseña generada'], $created);

        return self::SUCCESS;
    }
}
