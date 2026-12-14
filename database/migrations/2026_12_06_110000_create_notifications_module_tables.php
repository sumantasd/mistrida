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
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();

                $table->index(['notifiable_id', 'notifiable_type', 'read_at'], 'notifications_unread_idx');
            });
        }

        Schema::create('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 80)->unique();
            $table->string('title', 150);
            $table->text('content');
            $table->json('variables')->nullable();
            $table->string('channel', 30)->default('in_app');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('notification_delivery_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('notification_id')->nullable();
            $table->foreignId('template_id')->nullable()->constrained('notification_templates')->nullOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_type', 30);
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 30);
            $table->string('notification_type', 50);
            $table->string('title', 180);
            $table->text('message');
            $table->string('status', 30)->default('queued');
            $table->string('provider_key', 50)->nullable();
            $table->string('provider_response', 500)->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->unsignedSmallInteger('retry_count')->default(0);
            $table->timestamps();

            $table->index(['recipient_id', 'status'], 'notif_logs_recipient_status_idx');
            $table->index(['channel', 'status'], 'notif_logs_channel_status_idx');
            $table->index('created_at', 'notif_logs_created_idx');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'notifications.view',
            'notifications.send',
            'notifications.templates.manage',
            'notifications.settings.manage',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach (['super_admin', 'admin'] as $roleName) {
            if ($role = Role::where('name', $roleName)->where('guard_name', 'web')->first()) {
                $role->givePermissionTo($permissions);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_delivery_logs');
        Schema::dropIfExists('notification_templates');
        Schema::dropIfExists('notifications');
    }
};
