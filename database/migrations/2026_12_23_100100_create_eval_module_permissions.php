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
            'view evaluation structure',
            'manage evaluation structure',
            'view evaluation questions',
            'manage evaluation questions',
            'view evaluation question groups',
            'manage evaluation question groups',
            'view evaluation assignments',
            'manage evaluation assignments',
        ];

        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $adminRoles = Role::whereIn('name', ['Super Admin', 'Admin'])->get();
        foreach ($adminRoles as $role) {
            $role->givePermissionTo($permissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::whereIn('name', [
            'view evaluation structure',
            'manage evaluation structure',
            'view evaluation questions',
            'manage evaluation questions',
            'view evaluation question groups',
            'manage evaluation question groups',
            'view evaluation assignments',
            'manage evaluation assignments',
        ])->delete();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
