<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('eval_responses', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->after('total_score');
            $table->timestamp('accepted_at')->nullable()->after('status');
            $table->timestamp('rejected_at')->nullable()->after('accepted_at');
            $table->text('rejection_reason')->nullable()->after('rejected_at');
        });

        DB::table('eval_responses')->whereNull('status')->orWhere('status', '')->update(['status' => 'pending']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        Permission::firstOrCreate(['name' => 'view rejected evaluation reviews', 'guard_name' => 'web']);

        $adminRoles = Role::whereIn('name', ['Super Admin', 'Admin'])->get();
        foreach ($adminRoles as $role) {
            $role->givePermissionTo('view rejected evaluation reviews');
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::table('eval_responses', function (Blueprint $table) {
            $table->dropColumn(['status', 'accepted_at', 'rejected_at', 'rejection_reason']);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::where('name', 'view rejected evaluation reviews')->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
