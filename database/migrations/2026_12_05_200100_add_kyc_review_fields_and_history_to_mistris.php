<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('mistri_profiles', function (Blueprint $table) {
            $table->string('kyc_rejection_reason', 500)->nullable()->after('verified_at');
            $table->timestamp('kyc_submitted_at')->nullable()->after('kyc_rejection_reason');
        });

        Schema::create('mistri_verification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('reason', 500)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['mistri_profile_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mistri_verification_logs');

        Schema::table('mistri_profiles', function (Blueprint $table) {
            $table->dropColumn(['kyc_rejection_reason', 'kyc_submitted_at']);
        });
    }
};
