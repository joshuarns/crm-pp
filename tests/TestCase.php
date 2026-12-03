<?php

namespace Tests;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Spatie\Permission\Models\Role;

abstract class TestCase extends BaseTestCase
{
    /**
     * Crea un usuario del equipo con el rol dado.
     */
    protected function userWithRole(string $role = 'administrador'): User
    {
        if (! Role::where('name', $role)->exists()) {
            $this->seed(RolePermissionSeeder::class);
        }

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
