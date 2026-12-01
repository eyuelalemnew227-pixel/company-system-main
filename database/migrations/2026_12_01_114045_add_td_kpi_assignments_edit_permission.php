<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = 'training.td_kpi.assignments.edit';
        Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);

        $adminRoles = Role::whereIn('name', ['Super Admin', 'Admin'])->get();
        foreach ($adminRoles as $role) {
            $role->givePermissionTo($permission);
        }

        // Preserve edit access for roles that previously edited via the create permission.
        $rolesWithCreate = Role::permission('training.td_kpi.assignments.create')->get();
        foreach ($rolesWithCreate as $role) {
            $role->givePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::where('name', 'training.td_kpi.assignments.edit')->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
