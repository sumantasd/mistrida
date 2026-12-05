<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    public const ROLES = [
        'super_admin',
        'admin',
        'staff',
        'customer',
        'mistri',
    ];

    public const PERMISSIONS = [
        'auth.settings.manage',
        'users.manage',
        'roles.manage',
        'customers.manage',
        'mistris.manage',
        'mistris.verify',
        'bookings.view',
        'bookings.manage',
        'bookings.assign',
        'subscriptions.manage',
        'offers.manage',
        'reviews.manage',
        'support.manage',
        'reports.view',
        'audit_logs.view',
    ];

    /**
     * Seed Mistri Da's baseline roles and permissions idempotently.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $guard = 'web';

        foreach (self::PERMISSIONS as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => $guard,
            ]);
        }

        $roles = [];
        foreach (self::ROLES as $roleName) {
            $roles[$roleName] = Role::firstOrCreate([
                'name' => $roleName,
                'guard_name' => $guard,
            ]);
        }

        $roles['super_admin']->syncPermissions(self::PERMISSIONS);

        $roles['admin']->syncPermissions([
            'customers.manage',
            'mistris.manage',
            'mistris.verify',
            'bookings.view',
            'bookings.manage',
            'bookings.assign',
            'subscriptions.manage',
            'offers.manage',
            'reviews.manage',
            'support.manage',
            'reports.view',
        ]);

        $roles['staff']->syncPermissions([
            'bookings.view',
            'bookings.manage',
            'support.manage',
            'reports.view',
        ]);
    }
}
