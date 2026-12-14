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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_number', 40)->unique();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('mistri_id')->constrained('users')->restrictOnDelete();
            $table->string('payment_method', 30);
            $table->string('status', 30)->default('pending');
            $table->decimal('amount', 10, 2);
            $table->decimal('refunded_amount', 10, 2)->default(0.00);
            $table->char('currency', 3)->default('INR');
            $table->string('gateway_key', 40)->nullable();
            $table->string('reference_number', 120)->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();

            $table->index(['booking_id', 'status'], 'payments_booking_status_idx');
            $table->index(['customer_id', 'status'], 'payments_customer_status_idx');
            $table->index(['mistri_id', 'status'], 'payments_mistri_status_idx');
            $table->index(['payment_method', 'status'], 'payments_method_status_idx');
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_number', 40)->unique();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 30);
            $table->string('status', 30);
            $table->decimal('amount', 10, 2);
            $table->string('reference', 120)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['payment_id', 'created_at']);
        });

        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->string('commission_type', 20);
            $table->decimal('commission_value', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamp('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'effective_from']);
            $table->index(['service_id', 'is_active']);
            $table->index(['category_id', 'is_active']);
        });

        Schema::create('mistri_payouts', function (Blueprint $table) {
            $table->id();
            $table->string('payout_number', 40)->unique();
            $table->foreignId('mistri_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending');
            $table->string('payout_method', 40)->default('manual_bank');
            $table->string('payout_account_masked', 80)->nullable();
            $table->string('manual_reference', 120)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['mistri_id', 'status']);
        });

        Schema::create('payout_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_payout_id')->constrained('mistri_payouts')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reference', 120)->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['mistri_payout_id', 'created_at']);
        });

        Schema::create('mistri_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('mistri_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('commission_rule_id')->nullable()->constrained('commission_rules')->nullOnDelete();
            $table->decimal('gross_amount', 10, 2);
            $table->string('commission_type_snapshot', 20);
            $table->decimal('commission_rate_snapshot', 10, 2);
            $table->decimal('commission_amount', 10, 2);
            $table->decimal('net_amount', 10, 2);
            $table->string('status', 20)->default('available');
            $table->foreignId('payout_id')->nullable()->constrained('mistri_payouts')->nullOnDelete();
            $table->timestamp('calculated_at');
            $table->timestamps();

            $table->index(['mistri_id', 'status']);
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_number', 40)->unique();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('booking_id')->constrained('bookings')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('amount', 10, 2);
            $table->string('reason', 500);
            $table->string('status', 20)->default('pending');
            $table->string('manual_reference', 120)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['payment_id', 'status']);
            $table->index(['booking_id', 'status']);
        });

        if (! Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('group', 80);
                $table->string('key', 120);
                $table->text('value')->nullable();
                $table->boolean('is_public')->default(false);
                $table->timestamps();

                $table->unique(['group', 'key']);
            });
        }

        $perms = [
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
            'financial_reports.view',
            'financial_settings.manage',
        ];

        foreach ($perms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach (['super_admin', 'admin'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($perms);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('mistri_earnings');
        Schema::dropIfExists('payout_transactions');
        Schema::dropIfExists('mistri_payouts');
        Schema::dropIfExists('commission_rules');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payments');
    }
};
