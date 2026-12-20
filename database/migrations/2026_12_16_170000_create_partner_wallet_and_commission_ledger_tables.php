<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('partner_wallet_accounts')) {
            Schema::create('partner_wallet_accounts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('partner_id')->unique()->constrained('users')->restrictOnDelete();
                $table->decimal('balance', 12, 2)->default(0.00);
                $table->decimal('outstanding_balance', 12, 2)->default(0.00);
                $table->char('currency', 3)->default('INR');
                $table->string('status', 20)->default('active');
                $table->timestamps();

                $table->index('status', 'pwa_status_idx');
            });
        }

        if (! Schema::hasTable('partner_wallet_transactions')) {
            Schema::create('partner_wallet_transactions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('wallet_account_id')->constrained('partner_wallet_accounts')->restrictOnDelete();
                $table->foreignId('partner_id')->constrained('users')->restrictOnDelete();
                $table->string('transaction_type', 40);
                $table->string('direction', 10);
                $table->decimal('amount', 12, 2);
                $table->decimal('balance_before', 12, 2);
                $table->decimal('balance_after', 12, 2);
                $table->string('reference_type', 80)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('idempotency_key', 120)->nullable()->unique('pwt_idempotency_unique');
                $table->string('description', 500);
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['wallet_account_id', 'created_at'], 'pwt_account_created_idx');
                $table->index(['partner_id', 'transaction_type', 'created_at'], 'pwt_partner_type_created_idx');
                $table->index(['reference_type', 'reference_id'], 'pwt_reference_idx');
            });
        }

        if (! Schema::hasTable('partner_wallet_recharges')) {
            Schema::create('partner_wallet_recharges', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('wallet_account_id')->constrained('partner_wallet_accounts')->restrictOnDelete();
                $table->foreignId('partner_id')->constrained('users')->restrictOnDelete();
                $table->decimal('amount', 12, 2);
                $table->string('gateway', 40)->nullable();
                $table->string('gateway_order_id', 120)->nullable();
                $table->string('gateway_payment_id', 120)->nullable();
                $table->string('idempotency_key', 120)->unique('pwr_idempotency_unique');
                $table->string('status', 20)->default('pending');
                $table->timestamp('verified_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['partner_id', 'status'], 'pwr_partner_status_idx');
                $table->index('gateway_order_id', 'pwr_gateway_order_idx');
                $table->index('gateway_payment_id', 'pwr_gateway_payment_idx');
            });
        }

        if (! Schema::hasTable('booking_commission_ledgers')) {
            Schema::create('booking_commission_ledgers', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
                $table->foreignId('partner_id')->constrained('users')->restrictOnDelete();
                $table->foreignId('commission_rule_id')->nullable()->constrained('commission_rules')->nullOnDelete();
                $table->decimal('booking_amount', 12, 2);
                $table->decimal('commission_rate', 10, 2);
                $table->decimal('commission_amount', 12, 2);
                $table->decimal('wallet_deducted_amount', 12, 2)->default(0.00);
                $table->decimal('outstanding_amount', 12, 2)->default(0.00);
                $table->string('status', 30)->default('pending');
                $table->timestamp('calculated_at');
                $table->timestamp('settled_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['partner_id', 'status'], 'bcl_partner_status_idx');
                $table->index('calculated_at', 'bcl_calculated_at_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_commission_ledgers');
        Schema::dropIfExists('partner_wallet_recharges');
        Schema::dropIfExists('partner_wallet_transactions');
        Schema::dropIfExists('partner_wallet_accounts');
    }
};
