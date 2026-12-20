<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commission_rules') && ! Schema::hasColumn('commission_rules', 'partner_id')) {
            Schema::table('commission_rules', function (Blueprint $table): void {
                $table->foreignId('partner_id')
                    ->nullable()
                    ->after('service_id')
                    ->constrained('users')
                    ->nullOnDelete();

                $table->index(['partner_id', 'is_active'], 'cr_partner_active_idx');
            });
        }

        if (Schema::hasTable('booking_commission_ledgers')) {
            Schema::table('booking_commission_ledgers', function (Blueprint $table): void {
                $table->decimal('commission_rate', 10, 2)->nullable()->change();
                $table->decimal('commission_amount', 12, 2)->nullable()->change();
                $table->timestamp('calculated_at')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('commission_rules') && Schema::hasColumn('commission_rules', 'partner_id')) {
            Schema::table('commission_rules', function (Blueprint $table): void {
                $table->dropIndex('cr_partner_active_idx');
                $table->dropConstrainedForeignId('partner_id');
            });
        }
    }
};
