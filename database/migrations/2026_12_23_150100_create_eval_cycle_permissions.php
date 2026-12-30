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

        $permissions = [
            'view evaluation periods',
            'manage evaluation periods',
            'fill evaluations',
            'view evaluation records',
            'view evaluation results',
            'view evaluation reports',
            'view evaluation completion',
        ];

        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRoles = Role::whereIn('name', ['Super Admin', 'Admin'])->get();
        foreach ($adminRoles as $role) {
            $role->givePermissionTo($permissions);
        }

        $employeeRole = Role::where('name', 'Employee Role')->first();
        if ($employeeRole) {
            $employeeRole->givePermissionTo(['fill evaluations', 'view evaluation results']);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', [
            'view evaluation periods',
            'manage evaluation periods',
            'fill evaluations',
            'view evaluation records',
            'view evaluation results',
            'view evaluation reports',
            'view evaluation completion',
        ])->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
