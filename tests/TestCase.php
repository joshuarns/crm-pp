<?php

namespace Tests;

use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /**
     * Crea un usuario de empresa con el rol dado y fija su empresa como tenant activo
     * (en las pruebas de Volt no corre el middleware que lo hace en la app).
     */
    protected function companyUser(string $role = 'administrador', ?Company $company = null): User
    {
        if (! Role::where('name', $role)->exists()) {
            $this->seed(RolePermissionSeeder::class);
        }

        $user = User::factory()->create(['company_id' => $company?->id ?? Company::factory()]);
        $user->assignRole($role);

        app(Tenancy::class)->set($user->company_id);

        return $user;
    }
}
