<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Usuario demo de la empresa (administrador). Solo para desarrollo. */
class DemoUsersSeeder extends Seeder
{
    public const USERS = [
        ['Ana Administradora', 'admin@demo.test', 'administrador'],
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
