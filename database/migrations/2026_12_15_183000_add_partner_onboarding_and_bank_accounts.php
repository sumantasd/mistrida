<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mistri_profiles')) {
            Schema::table('mistri_profiles', function (Blueprint $table): void {
                if (! Schema::hasColumn('mistri_profiles', 'application_status')) {
                    $table->string('application_status', 32)->default('pending_review')->after('verification_status');
                }
                if (! Schema::hasColumn('mistri_profiles', 'onboarding_step')) {
                    $table->unsignedTinyInteger('onboarding_step')->default(1)->after('application_status');
                }
                if (! Schema::hasColumn('mistri_profiles', 'dob')) {
                    $table->date('dob')->nullable()->after('gender');
                }
                if (! Schema::hasColumn('mistri_profiles', 'display_name')) {
                    $table->string('display_name', 120)->nullable()->after('provider_code');
                }
                if (! Schema::hasColumn('mistri_profiles', 'work_description')) {
                    $table->text('work_description')->nullable()->after('bio');
                }
                if (! Schema::hasColumn('mistri_profiles', 'languages')) {
                    $table->json('languages')->nullable()->after('work_description');
                }
                if (! Schema::hasColumn('mistri_profiles', 'state')) {
                    $table->string('state', 100)->nullable()->after('service_area_summary');
                }
                if (! Schema::hasColumn('mistri_profiles', 'city')) {
                    $table->string('city', 100)->nullable()->after('state');
                }
                if (! Schema::hasColumn('mistri_profiles', 'pincode')) {
                    $table->string('pincode', 12)->nullable()->after('city');
                }
                if (! Schema::hasColumn('mistri_profiles', 'service_radius_km')) {
                    $table->unsignedSmallInteger('service_radius_km')->nullable()->after('pincode');
                }
                if (! Schema::hasColumn('mistri_profiles', 'application_submitted_at')) {
                    $table->timestamp('application_submitted_at')->nullable()->after('kyc_submitted_at');
                }
            });
        }

        if (! Schema::hasTable('mistri_bank_accounts')) {
            Schema::create('mistri_bank_accounts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('mistri_profile_id')->unique()->constrained('mistri_profiles')->cascadeOnDelete();
                $table->string('account_holder_name', 120);
                $table->string('bank_name', 120);
                $table->text('account_number_encrypted');
                $table->string('account_number_masked', 32);
                $table->string('ifsc_code', 16);
                $table->string('account_type', 24)->default('savings');
                $table->string('upi_id', 120)->nullable();
                $table->boolean('is_verified')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mistri_bank_accounts');

        if (Schema::hasTable('mistri_profiles')) {
            Schema::table('mistri_profiles', function (Blueprint $table): void {
                foreach ([
                    'application_status',
                    'onboarding_step',
                    'dob',
                    'display_name',
                    'work_description',
                    'languages',
                    'state',
                    'city',
                    'pincode',
                    'service_radius_km',
                    'application_submitted_at',
                ] as $col) {
                    if (Schema::hasColumn('mistri_profiles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
