<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (! Schema::hasColumn('users', 'preferred_service_area_id')) {
                    $table->foreignId('preferred_service_area_id')
                        ->nullable()
                        ->after('preferred_city_id')
                        ->constrained('service_areas')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('users', 'preferred_latitude')) {
                    $table->decimal('preferred_latitude', 10, 7)->nullable()->after('preferred_location_label');
                }
                if (! Schema::hasColumn('users', 'preferred_longitude')) {
                    $table->decimal('preferred_longitude', 10, 7)->nullable()->after('preferred_latitude');
                }
            });
        }

        if (Schema::hasTable('customer_addresses')) {
            Schema::table('customer_addresses', function (Blueprint $table): void {
                if (! Schema::hasColumn('customer_addresses', 'latitude')) {
                    $table->decimal('latitude', 10, 7)->nullable()->after('service_area_id');
                }
                if (! Schema::hasColumn('customer_addresses', 'longitude')) {
                    $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
                }
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                if (! Schema::hasColumn('bookings', 'customer_latitude')) {
                    $table->decimal('customer_latitude', 10, 7)->nullable()->after('service_area_id');
                }
                if (! Schema::hasColumn('bookings', 'customer_longitude')) {
                    $table->decimal('customer_longitude', 10, 7)->nullable()->after('customer_latitude');
                }
                if (! Schema::hasColumn('bookings', 'distance_km_snapshot')) {
                    $table->decimal('distance_km_snapshot', 6, 2)->nullable()->after('customer_longitude');
                }
                if (! Schema::hasColumn('bookings', 'is_out_of_area')) {
                    $table->boolean('is_out_of_area')->default(false)->after('distance_km_snapshot');
                }
            });
        }

        if (Schema::hasTable('mistri_profiles')) {
            Schema::table('mistri_profiles', function (Blueprint $table): void {
                if (! Schema::hasColumn('mistri_profiles', 'allow_out_of_area')) {
                    $table->boolean('allow_out_of_area')->default(false)->after('current_longitude');
                }
                if (! Schema::hasColumn('mistri_profiles', 'max_travel_distance_km')) {
                    $table->decimal('max_travel_distance_km', 5, 2)->nullable()->after('allow_out_of_area');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('mistri_profiles')) {
            Schema::table('mistri_profiles', function (Blueprint $table): void {
                foreach (['max_travel_distance_km', 'allow_out_of_area'] as $col) {
                    if (Schema::hasColumn('mistri_profiles', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                foreach (['is_out_of_area', 'distance_km_snapshot', 'customer_longitude', 'customer_latitude'] as $col) {
                    if (Schema::hasColumn('bookings', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('customer_addresses')) {
            Schema::table('customer_addresses', function (Blueprint $table): void {
                foreach (['longitude', 'latitude'] as $col) {
                    if (Schema::hasColumn('customer_addresses', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table): void {
                if (Schema::hasColumn('users', 'preferred_service_area_id')) {
                    $table->dropConstrainedForeignId('preferred_service_area_id');
                }
                foreach (['preferred_longitude', 'preferred_latitude'] as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
