<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_profiles')) {
            Schema::table('customer_profiles', function (Blueprint $table): void {
                if (! Schema::hasColumn('customer_profiles', 'house_number')) {
                    $table->string('house_number', 120)->nullable()->after('dob');
                }
                if (! Schema::hasColumn('customer_profiles', 'street_area')) {
                    $table->string('street_area', 200)->nullable()->after('house_number');
                }
                if (! Schema::hasColumn('customer_profiles', 'landmark')) {
                    $table->string('landmark', 160)->nullable()->after('street_area');
                }
                if (! Schema::hasColumn('customer_profiles', 'city')) {
                    $table->string('city', 100)->nullable()->after('landmark');
                }
                if (! Schema::hasColumn('customer_profiles', 'state')) {
                    $table->string('state', 100)->nullable()->after('city');
                }
                if (! Schema::hasColumn('customer_profiles', 'pincode')) {
                    $table->string('pincode', 12)->nullable()->after('state');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customer_profiles')) {
            Schema::table('customer_profiles', function (Blueprint $table): void {
                foreach (['house_number', 'street_area', 'landmark', 'city', 'state', 'pincode'] as $col) {
                    if (Schema::hasColumn('customer_profiles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
