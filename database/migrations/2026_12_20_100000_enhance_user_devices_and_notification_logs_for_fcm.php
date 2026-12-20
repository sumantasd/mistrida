<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_devices', function (Blueprint $table): void {
            if (! Schema::hasColumn('user_devices', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('app_version');
            }
            if (! Schema::hasColumn('user_devices', 'last_token_updated_at')) {
                $table->timestamp('last_token_updated_at')->nullable()->after('last_active_at');
            }
            if (! Schema::hasColumn('user_devices', 'last_notified_at')) {
                $table->timestamp('last_notified_at')->nullable()->after('last_token_updated_at');
            }
            if (! Schema::hasColumn('user_devices', 'revoked_at')) {
                $table->timestamp('revoked_at')->nullable()->after('last_notified_at');
            }
            if (! Schema::hasColumn('user_devices', 'revocation_reason')) {
                $table->string('revocation_reason', 255)->nullable()->after('revoked_at');
            }
        });

        Schema::table('notification_delivery_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_delivery_logs', 'booking_id')) {
                $table->foreignId('booking_id')
                    ->nullable()
                    ->after('notification_id')
                    ->constrained('bookings')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('notification_delivery_logs', 'user_device_id')) {
                $table->foreignId('user_device_id')
                    ->nullable()
                    ->after('recipient_id')
                    ->constrained('user_devices')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('notification_delivery_logs', 'error_message')) {
                $table->text('error_message')->nullable()->after('provider_response');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_delivery_logs', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_delivery_logs', 'booking_id')) {
                $table->dropConstrainedForeignId('booking_id');
            }
            if (Schema::hasColumn('notification_delivery_logs', 'user_device_id')) {
                $table->dropConstrainedForeignId('user_device_id');
            }
            if (Schema::hasColumn('notification_delivery_logs', 'error_message')) {
                $table->dropColumn('error_message');
            }
        });

        Schema::table('user_devices', function (Blueprint $table): void {
            foreach (['is_active', 'last_token_updated_at', 'last_notified_at', 'revoked_at', 'revocation_reason'] as $col) {
                if (Schema::hasColumn('user_devices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
