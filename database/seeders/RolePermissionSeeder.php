<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Roles y permisos (globales; los datos se aíslan por empresa).
 * - administrador: todo, incluida la configuración y los usuarios.
 * - coordinador: gestiona clientes, proyectos y tareas.
 * - colaborador: trabaja tareas (crear, mover, comentar).
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()['cache']->forget('spatie.permission.cache');

        $permissions = [
            'users.manage',     // alta/edición/activar usuarios de la empresa
            'settings.manage',  // datos y logo de la empresa
            'clients.manage',   // alta/edición de clientes
            'projects.manage',  // alta/edición de proyectos
            'tasks.manage',     // crear/editar/mover/comentar tareas
            'tasks.delete',     // eliminar tareas
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $roles = [
            'administrador' => $permissions,
            'coordinador' => ['clients.manage', 'projects.manage', 'tasks.manage', 'tasks.delete'],
            'colaborador' => ['tasks.manage'],
        ];

        foreach ($roles as $role => $rolePermissions) {
            Role::firstOrCreate(['name' => $role])->syncPermissions($rolePermissions);
        }
    }
}
