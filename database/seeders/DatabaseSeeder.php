<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Roles y permisos.
        $this->call(RolePermissionSeeder::class);

        // Datos demo: usuario administrador, empresas (clientes), proyectos y tareas.
        $this->call([
            DemoUsersSeeder::class,
            DemoProjectsSeeder::class,
        ]);
    }
}
