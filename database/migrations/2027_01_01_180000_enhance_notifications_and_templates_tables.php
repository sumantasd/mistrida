<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_templates', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_templates', 'image_path')) {
                $table->string('image_path', 500)->nullable()->after('content');
            }
            if (! Schema::hasColumn('notification_templates', 'notification_type')) {
                $table->string('notification_type', 50)->default('general')->after('channel');
            }
            if (! Schema::hasColumn('notification_templates', 'action_url')) {
                $table->string('action_url', 500)->nullable()->after('notification_type');
            }
            if (! Schema::hasColumn('notification_templates', 'target_app')) {
                $table->string('target_app', 30)->default('both')->after('action_url');
            }
        });

        Schema::table('notification_delivery_logs', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_delivery_logs', 'image_path')) {
                $table->string('image_path', 500)->nullable()->after('message');
            }
            if (! Schema::hasColumn('notification_delivery_logs', 'action_url')) {
                $table->string('action_url', 500)->nullable()->after('image_path');
            }
            if (! Schema::hasColumn('notification_delivery_logs', 'target_audience')) {
                $table->string('target_audience', 50)->nullable()->after('recipient_type');
            }
            if (! Schema::hasColumn('notification_delivery_logs', 'target_app')) {
                $table->string('target_app', 30)->nullable()->after('target_audience');
            }
            if (! Schema::hasColumn('notification_delivery_logs', 'batch_key')) {
                $table->string('batch_key', 100)->nullable()->after('idempotency_key');
                $table->index('batch_key', 'notif_logs_batch_key_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_delivery_logs', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_delivery_logs', 'batch_key')) {
                $table->dropIndex('notif_logs_batch_key_idx');
                $table->dropColumn('batch_key');
            }
            foreach (['image_path', 'action_url', 'target_audience', 'target_app'] as $col) {
                if (Schema::hasColumn('notification_delivery_logs', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('notification_templates', function (Blueprint $table): void {
            foreach (['image_path', 'notification_type', 'action_url', 'target_app'] as $col) {
                if (Schema::hasColumn('notification_templates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
