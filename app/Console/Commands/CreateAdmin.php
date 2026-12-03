<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Crea (o actualiza) un usuario administrador.
 * Uso: php artisan app:create-admin "Nombre" correo@dominio.com
 * La contraseña se pide de forma oculta (o se pasa con --password).
 */
class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin {name} {email} {--password= : Contraseña (si se omite, se pide de forma oculta)}';

    protected $description = 'Crea o actualiza un usuario administrador';

    public function handle(): int
    {
        $password = $this->option('password') ?: $this->secret('Contraseña (mín. 8 caracteres)');

        if (! is_string($password) || mb_strlen($password) < 8) {
            $this->error('La contraseña debe tener al menos 8 caracteres.');

            return self::FAILURE;
        }

        $user = User::updateOrCreate(
            ['email' => $this->argument('email')],
            [
                'name' => $this->argument('name'),
                'password' => Hash::make($password),
                'active' => true,
            ]
        );

        $user->syncRoles(['administrador']);

        $this->info("Administrador listo: {$user->email}");

        return self::SUCCESS;
    }
}
