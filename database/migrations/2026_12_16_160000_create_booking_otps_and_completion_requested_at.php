<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->string('status', 50)->default('pending')->change();
                if (! Schema::hasColumn('bookings', 'completion_requested_at')) {
                    $table->timestamp('completion_requested_at')->nullable()->after('started_at');
                }
            });
        }

        if (Schema::hasTable('booking_status_histories')) {
            Schema::table('booking_status_histories', function (Blueprint $table): void {
                $table->string('from_status', 50)->nullable()->change();
                $table->string('to_status', 50)->change();
            });
        }

        if (! Schema::hasTable('booking_otps')) {
            Schema::create('booking_otps', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('booking_id')->constrained('bookings')->cascadeOnDelete();
                $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('mistri_id')->constrained('users')->cascadeOnDelete();
                $table->string('purpose', 32);
                $table->string('otp_hash', 255);
                $table->text('customer_code_encrypted')->nullable();
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->unsignedTinyInteger('max_attempts')->default(5);
                $table->timestamp('expires_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('invalidated_at')->nullable();
                $table->timestamps();

                $table->index(['booking_id', 'purpose', 'consumed_at', 'invalidated_at'], 'booking_otps_lookup_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_otps');

        if (Schema::hasTable('bookings') && Schema::hasColumn('bookings', 'completion_requested_at')) {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->dropColumn('completion_requested_at');
            });
        }
    }
};
