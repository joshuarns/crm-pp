<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Usuarios demo (administrador y colaborador). Solo para desarrollo. */
class DemoUsersSeeder extends Seeder
{
    public const USERS = [
        ['Ana Administradora', 'admin@demo.test', 'administrador'],
        ['Carlos Colaborador', 'colaborador@demo.test', 'colaborador'],
    ];

    public function run(): void
    {
        foreach (self::USERS as [$name, $email, $role]) {
            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'password' => Hash::make('password'), 'active' => true],
            );
            $user->syncRoles([$role]);
        }
    }
}
