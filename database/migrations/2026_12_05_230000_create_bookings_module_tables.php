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
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('booking_number', 30)->unique();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('mistri_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('service_id')->constrained('services')->restrictOnDelete();
            $table->foreignId('service_area_id')->nullable()->constrained('service_areas')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->date('scheduled_date');
            $table->time('scheduled_time');
            $table->json('address_snapshot');
            $table->text('problem_description');
            $table->string('service_name_snapshot', 200);
            $table->string('pricing_type_snapshot', 30);
            $table->decimal('service_base_price_snapshot', 10, 2);
            $table->decimal('inspection_fee_snapshot', 10, 2)->default(0.00);
            $table->decimal('addons_total_snapshot', 10, 2)->default(0.00);
            $table->decimal('estimated_total_snapshot', 10, 2);
            $table->timestamp('request_expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'status'], 'bookings_customer_status_idx');
            $table->index(['mistri_id', 'status'], 'bookings_mistri_status_idx');
            $table->index(['status', 'request_expires_at'], 'bookings_status_expiry_idx');
            $table->index(['scheduled_date', 'status'], 'bookings_schedule_status_idx');
        });

        Schema::create('booking_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('service_addon_id')->nullable()->constrained('service_addons')->nullOnDelete();
            $table->string('addon_name_snapshot', 150);
            $table->decimal('addon_price_snapshot', 10, 2);
            $table->timestamps();

            $table->index('booking_id');
        });

        Schema::create('booking_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('file_path', 500);
            $table->string('original_name', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size');
            $table->timestamps();

            $table->index('booking_id');
        });

        Schema::create('booking_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['booking_id', 'created_at']);
        });

        Schema::create('booking_reassignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignId('from_mistri_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_mistri_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reassigned_by')->constrained('users')->restrictOnDelete();
            $table->boolean('customer_consent_recorded')->default(false);
            $table->timestamp('customer_consent_at');
            $table->string('consent_method', 60);
            $table->string('consent_notes', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['booking_id', 'created_at']);
        });

        $perms = [
            'bookings.view',
            'bookings.create',
            'bookings.update',
            'bookings.confirm',
            'bookings.cancel',
            'bookings.reassign',
            'bookings.history.view',
        ];

        foreach ($perms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach (['super_admin', 'admin'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($perms);
        }

        $staffRole = Role::query()->where('name', 'staff')->where('guard_name', 'web')->first();
        $staffRole?->givePermissionTo([
            'bookings.view',
            'bookings.update',
            'bookings.confirm',
            'bookings.cancel',
            'bookings.reassign',
            'bookings.history.view',
        ]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_reassignments');
        Schema::dropIfExists('booking_status_histories');
        Schema::dropIfExists('booking_attachments');
        Schema::dropIfExists('booking_addons');
        Schema::dropIfExists('bookings');
    }
};
