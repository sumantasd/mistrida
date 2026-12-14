<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->text('description')->nullable();
            $table->string('billing_interval', 20)->default('monthly');
            $table->decimal('price', 10, 2)->default(0.00);
            $table->unsignedInteger('duration_days')->default(30);
            $table->json('benefits')->nullable();
            $table->boolean('priority_access')->default(false);
            $table->boolean('exclusive_offers')->default(false);
            $table->boolean('special_support')->default(false);
            $table->boolean('booking_priority')->default(false);
            $table->boolean('is_free_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'display_order'], 'sub_plans_active_order_idx');
            $table->index('is_free_default', 'sub_plans_free_default_idx');
        });

        Schema::create('customer_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('subscription_number', 40)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('status', 30)->default('pending');
            $table->decimal('price_snapshot', 10, 2)->default(0.00);
            $table->string('billing_interval_snapshot', 20);
            $table->unsignedInteger('duration_days_snapshot')->default(30);
            $table->boolean('priority_access_snapshot')->default(false);
            $table->boolean('exclusive_offers_snapshot')->default(false);
            $table->boolean('special_support_snapshot')->default(false);
            $table->boolean('booking_priority_snapshot')->default(false);
            $table->string('activation_source', 30)->default('online_payment');
            $table->string('manual_reason', 500)->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->foreignId('renewed_from_id')->nullable()->constrained('customer_subscriptions')->nullOnDelete();
            $table->timestamp('last_expiry_reminder_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'status'], 'cust_subs_customer_status_idx');
            $table->index(['status', 'ends_at'], 'cust_subs_status_ends_idx');
            $table->index(['plan_id', 'status'], 'cust_subs_plan_status_idx');
        });

        Schema::create('subscription_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_subscription_id')->constrained('customer_subscriptions')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 50);
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('reason', 500)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['customer_subscription_id', 'created_at'], 'sub_histories_sub_created_idx');
            $table->index(['customer_id', 'created_at'], 'sub_histories_cust_created_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_id')->nullable()->change();
            $table->unsignedBigInteger('mistri_id')->nullable()->change();
            $table->string('payment_purpose', 30)->default('booking')->after('payment_number');
            $table->foreignId('customer_subscription_id')->nullable()->after('booking_id')
                ->constrained('customer_subscriptions')->nullOnDelete();

            $table->index(['customer_subscription_id', 'status'], 'payments_sub_status_idx');
            $table->index(['payment_purpose', 'status'], 'payments_purpose_status_idx');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->boolean('is_priority_booking')->default(false)->after('status');
            $table->index(['mistri_id', 'is_priority_booking', 'status'], 'bookings_mistri_priority_status_idx');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->boolean('is_premium_only')->default(false)->after('is_active');
        });

        $permissions = [
            'subscriptions.view',
            'subscriptions.manage',
            'subscriptions.plans.manage',
            'subscriptions.activate_manual',
            'subscriptions.settings.manage',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach (['super_admin', 'admin'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Forward-only migration policy; no destructive rollback.
    }
};
