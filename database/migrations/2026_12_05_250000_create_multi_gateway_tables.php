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
        Schema::table('payments', function (Blueprint $table) {
            $table->string('gateway_order_id', 120)->nullable()->after('gateway_key');
            $table->string('gateway_payment_id', 120)->nullable()->after('gateway_order_id');
            $table->string('gateway_session_id', 255)->nullable()->after('gateway_payment_id');
            $table->string('gateway_environment', 20)->nullable()->after('gateway_session_id');
            $table->string('gateway_status', 40)->nullable()->after('gateway_environment');
            $table->string('checkout_url', 500)->nullable()->after('gateway_status');

            $table->index('gateway_order_id', 'payments_gateway_order_idx');
        });

        Schema::create('integration_setting_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_setting_id')->constrained('integration_settings')->cascadeOnDelete();
            $table->string('provider_key', 80);
            $table->unsignedInteger('version')->default(1);
            $table->string('environment', 20)->default('sandbox');
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_active')->default(false);
            $table->json('public_config')->nullable();
            $table->text('encrypted_credentials')->nullable();
            $table->string('connection_test_status', 30)->nullable();
            $table->string('connection_test_message', 500)->nullable();
            $table->string('action', 40);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->index(['provider_key', 'version'], 'int_setting_hist_provider_ver_idx');
        });

        Schema::create('payment_webhook_logs', function (Blueprint $table) {
            $table->id();
            $table->string('provider_key', 40);
            $table->string('event_id', 120);
            $table->string('event_type', 80)->nullable();
            $table->string('gateway_order_id', 120)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->boolean('signature_valid')->default(false);
            $table->string('processing_status', 30);
            $table->string('error_message', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['provider_key', 'event_id'], 'webhook_provider_event_unique');
            $table->index(['gateway_order_id', 'provider_key'], 'webhook_order_provider_idx');
        });

        // Ensure baseline provider rows exist with PhonePe marked as initial preferred default (inactive until configured).
        $now = now();
        foreach (['phonepe', 'cashfree', 'razorpay'] as $providerKey) {
            $exists = DB::table('integration_settings')
                ->where('category', 'payment')
                ->where('provider_key', $providerKey)
                ->exists();

            if (! $exists) {
                DB::table('integration_settings')->insert([
                    'category' => 'payment',
                    'provider_key' => $providerKey,
                    'is_enabled' => false,
                    'is_default' => $providerKey === 'phonepe',
                    'public_config' => json_encode(['environment' => 'sandbox', 'version' => 1]),
                    'encrypted_credentials' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Seed granular gateway permissions idempotently.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'payments.gateway.view',
            'payments.gateway.manage',
            'payments.gateway.test',
            'payments.gateway.activate',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        if ($superAdmin = Role::where('name', 'super_admin')->where('guard_name', 'web')->first()) {
            $superAdmin->givePermissionTo($permissions);
        }

        if ($admin = Role::where('name', 'admin')->where('guard_name', 'web')->first()) {
            $admin->givePermissionTo(['payments.gateway.view']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_logs');
        Schema::dropIfExists('integration_setting_histories');

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_gateway_order_idx');
            $table->dropColumn([
                'gateway_order_id',
                'gateway_payment_id',
                'gateway_session_id',
                'gateway_environment',
                'gateway_status',
                'checkout_url',
            ]);
        });
    }
};
