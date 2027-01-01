<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_devices', function (Blueprint $table): void {
            if (! Schema::hasColumn('user_devices', 'app_type')) {
                $table->string('app_type', 20)->default('customer')->after('user_id');
                $table->index(['app_type', 'is_active'], 'user_devices_app_active_idx');
            }
            if (! Schema::hasColumn('user_devices', 'first_opened_at')) {
                $table->timestamp('first_opened_at')->nullable()->after('last_active_at');
            }
            if (! Schema::hasColumn('user_devices', 'welcome_scheduled_at')) {
                $table->timestamp('welcome_scheduled_at')->nullable()->after('first_opened_at');
            }
            if (! Schema::hasColumn('user_devices', 'welcome_sent_at')) {
                $table->timestamp('welcome_sent_at')->nullable()->after('welcome_scheduled_at');
            }
        });

        Schema::table('user_devices', function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::table('notification_delivery_logs', function (Blueprint $table): void {
            $table->unsignedBigInteger('recipient_id')->nullable()->change();
        });

        if (! Schema::hasTable('scheduled_notifications')) {
            Schema::create('scheduled_notifications', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 180);
                $table->text('message');
                $table->string('image_path', 500)->nullable();
                $table->string('notification_type', 50)->default('general');
                $table->string('action_url', 500)->nullable();
                $table->string('channel', 30)->default('push');
                $table->string('target_audience', 50);
                $table->string('target_app', 30)->default('customer');
                $table->json('recipient_ids')->nullable();
                $table->foreignId('target_device_id')->nullable()->constrained('user_devices')->nullOnDelete();
                $table->foreignId('template_id')->nullable()->constrained('notification_templates')->nullOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('scheduled_for');
                $table->string('status', 30)->default('pending');
                $table->string('batch_key', 100)->unique();
                $table->string('idempotency_key', 100)->unique();
                $table->unsignedInteger('sent_count')->default(0);
                $table->unsignedInteger('failed_count')->default(0);
                $table->text('error_message')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->timestamps();

                $table->index(['status', 'scheduled_for'], 'sched_notif_status_due_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_notifications');

        Schema::table('user_devices', function (Blueprint $table): void {
            if (Schema::hasIndex('user_devices', 'user_devices_app_active_idx')) {
                $table->dropIndex('user_devices_app_active_idx');
            }
            foreach (['app_type', 'first_opened_at', 'welcome_scheduled_at', 'welcome_sent_at'] as $col) {
                if (Schema::hasColumn('user_devices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
