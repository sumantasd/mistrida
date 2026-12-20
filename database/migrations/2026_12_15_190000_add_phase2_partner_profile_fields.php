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
                if (! Schema::hasColumn('mistri_profiles', 'headline')) {
                    $table->string('headline', 160)->nullable()->after('display_name');
                }
                if (! Schema::hasColumn('mistri_profiles', 'alternate_phone')) {
                    $table->string('alternate_phone', 20)->nullable()->after('dob');
                }
                if (! Schema::hasColumn('mistri_profiles', 'address_line')) {
                    $table->string('address_line', 255)->nullable()->after('service_area_summary');
                }
                if (! Schema::hasColumn('mistri_profiles', 'preferred_language')) {
                    $table->string('preferred_language', 16)->default('en')->after('languages');
                }
                if (! Schema::hasColumn('mistri_profiles', 'service_pincodes')) {
                    $table->json('service_pincodes')->nullable()->after('pincode');
                }
                if (! Schema::hasColumn('mistri_profiles', 'work_history')) {
                    $table->text('work_history')->nullable()->after('work_description');
                }
            });
        }

        if (Schema::hasTable('mistri_service_prices') && ! Schema::hasColumn('mistri_service_prices', 'pricing_type')) {
            Schema::table('mistri_service_prices', function (Blueprint $table): void {
                $table->string('pricing_type', 24)->default('fixed')->after('price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mistri_service_prices') && Schema::hasColumn('mistri_service_prices', 'pricing_type')) {
            Schema::table('mistri_service_prices', function (Blueprint $table): void {
                $table->dropColumn('pricing_type');
            });
        }

        if (Schema::hasTable('mistri_profiles')) {
            Schema::table('mistri_profiles', function (Blueprint $table): void {
                foreach ([
                    'headline',
                    'alternate_phone',
                    'address_line',
                    'preferred_language',
                    'service_pincodes',
                    'work_history',
                ] as $col) {
                    if (Schema::hasColumn('mistri_profiles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
