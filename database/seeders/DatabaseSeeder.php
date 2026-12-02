<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Roles y permisos (globales).
        $this->call(RolePermissionSeeder::class);

        // Empresa demo con sus usuarios, clientes, proyectos y tareas.
        $company = Company::firstOrCreate(
            ['slug' => 'demo'],
            [
                'name' => 'Agencia Demo',
                'brand_color' => '#4f46e5',
                'timezone' => config('app.timezone', 'America/Mexico_City'),
                'active' => true,
            ]
        );

        $tenancy = app(Tenancy::class);
        $tenancy->set($company->id);

        try {
            $this->call([
                DemoUsersSeeder::class,
                DemoProjectsSeeder::class,
            ]);
        } finally {
            $tenancy->set(null);
        }

        // Super-admin de la plataforma (demo).
        User::firstOrCreate(
            ['email' => 'super@demo.test'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('password'),
                'active' => true,
                'is_super_admin' => true,
                'company_id' => null,
            ]
        );
    }
}
