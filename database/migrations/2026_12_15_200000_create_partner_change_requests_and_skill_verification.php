<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('partner_change_requests')) {
            Schema::create('partner_change_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
                $table->string('request_type', 40); // category, service, skill, price, area_add, area_remove
                $table->unsignedBigInteger('target_id')->nullable();
                $table->json('current_payload')->nullable();
                $table->json('requested_payload')->nullable();
                $table->string('status', 24)->default('pending'); // pending, approved, rejected
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('rejection_reason', 500)->nullable();
                $table->timestamps();

                $table->index(['mistri_profile_id', 'status', 'request_type'], 'pcr_profile_status_type_idx');
                $table->index(['status', 'created_at'], 'pcr_status_created_idx');
            });
        }

        if (Schema::hasTable('mistri_skills')) {
            Schema::table('mistri_skills', function (Blueprint $table): void {
                if (! Schema::hasColumn('mistri_skills', 'verification_status')) {
                    $table->string('verification_status', 24)->default('pending')->after('is_verified_claim');
                }
                if (! Schema::hasColumn('mistri_skills', 'rejection_reason')) {
                    $table->string('rejection_reason', 500)->nullable()->after('verification_status');
                }
                if (! Schema::hasColumn('mistri_skills', 'reviewed_by')) {
                    $table->foreignId('reviewed_by')->nullable()->after('rejection_reason')->constrained('users')->nullOnDelete();
                }
                if (! Schema::hasColumn('mistri_skills', 'reviewed_at')) {
                    $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
                }
            });

            DB::table('mistri_skills')
                ->where('is_verified_claim', true)
                ->update(['verification_status' => 'verified']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mistri_skills')) {
            Schema::table('mistri_skills', function (Blueprint $table): void {
                if (Schema::hasColumn('mistri_skills', 'reviewed_by')) {
                    $table->dropConstrainedForeignId('reviewed_by');
                }
                foreach (['reviewed_at', 'rejection_reason', 'verification_status'] as $col) {
                    if (Schema::hasColumn('mistri_skills', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::dropIfExists('partner_change_requests');
    }
};
