<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payments') && ! Schema::hasColumn('payments', 'partner_wallet_recharge_id')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->foreignId('partner_wallet_recharge_id')
                    ->nullable()
                    ->after('customer_subscription_id')
                    ->constrained('partner_wallet_recharges')
                    ->nullOnDelete();

                $table->index('partner_wallet_recharge_id', 'payments_wallet_recharge_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payments') && Schema::hasColumn('payments', 'partner_wallet_recharge_id')) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->dropIndex('payments_wallet_recharge_idx');
                $table->dropConstrainedForeignId('partner_wallet_recharge_id');
            });
        }
    }
};
