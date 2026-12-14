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
        'services.manage',
        'service_categories.manage',
        'service_pricing.manage',
        'locations.manage',
        'bookings.view',
        'bookings.create',
        'bookings.update',
        'bookings.confirm',
        'bookings.cancel',
        'bookings.reassign',
        'bookings.history.view',
        'bookings.manage',
        'bookings.assign',
        'payments.view',
        'payments.manage',
        'payments.confirm',
        'commission.view',
        'commission.manage',
        'earnings.view',
        'payouts.view',
        'payouts.manage',
        'refunds.view',
        'refunds.manage',
        'gateway.manage',
        'payments.gateway.view',
        'payments.gateway.manage',
        'payments.gateway.test',
        'payments.gateway.activate',
        'financial_reports.view',
        'financial_settings.manage',
        'subscriptions.view',
        'subscriptions.manage',
        'subscriptions.plans.manage',
        'subscriptions.activate_manual',
        'subscriptions.settings.manage',
        'notifications.view',
        'notifications.send',
        'notifications.templates.manage',
        'notifications.settings.manage',
        'offers.view',
        'offers.manage',
        'campaigns.manage',
        'banners.manage',
        'reviews.view',
        'reviews.moderate',
        'reviews.manage',
        'support.view',
        'support.manage',
        'support.assign',
        'support.escalate',
        'reports.view',
        'reports.export',
        'website.view',
        'website.manage',
        'website.publish',
        'website.media.manage',
        'website.seo.manage',
        'website.inquiries.manage',
        'maintenance.view',
        'maintenance.manage',
        'backups.view',
        'backups.create',
        'backups.download',
        'backups.delete',
        'backups.restore',
        'system.health.view',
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
            'services.manage',
            'service_categories.manage',
            'service_pricing.manage',
            'locations.manage',
            'bookings.view',
            'bookings.create',
            'bookings.update',
            'bookings.confirm',
            'bookings.cancel',
            'bookings.reassign',
            'bookings.history.view',
            'bookings.manage',
            'bookings.assign',
            'payments.view',
            'payments.manage',
            'payments.confirm',
            'commission.view',
            'commission.manage',
            'earnings.view',
            'payouts.view',
            'payouts.manage',
            'refunds.view',
            'refunds.manage',
            'gateway.manage',
            'payments.gateway.view',
            'financial_reports.view',
            'financial_settings.manage',
            'subscriptions.view',
            'subscriptions.manage',
            'subscriptions.plans.manage',
            'subscriptions.activate_manual',
            'subscriptions.settings.manage',
            'notifications.view',
            'notifications.send',
            'notifications.templates.manage',
            'notifications.settings.manage',
            'offers.view',
            'offers.manage',
            'campaigns.manage',
            'banners.manage',
            'reviews.view',
            'reviews.moderate',
            'reviews.manage',
            'support.view',
            'support.manage',
            'support.assign',
            'support.escalate',
            'reports.view',
            'reports.export',
            'website.view',
            'website.manage',
            'website.publish',
            'website.media.manage',
            'website.seo.manage',
            'website.inquiries.manage',
            'maintenance.view',
            'backups.view',
            'system.health.view',
        ]);

        $roles['staff']->syncPermissions([
            'bookings.view',
            'bookings.update',
            'bookings.confirm',
            'bookings.cancel',
            'bookings.reassign',
            'bookings.history.view',
            'bookings.manage',
            'support.manage',
            'reports.view',
        ]);
    }
}
