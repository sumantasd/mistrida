<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_addresses')) {
            Schema::table('customer_addresses', function (Blueprint $table): void {
                if (! Schema::hasColumn('customer_addresses', 'address_type')) {
                    $table->string('address_type', 20)->default('home')->after('label');
                }
                if (! Schema::hasColumn('customer_addresses', 'house_flat_building')) {
                    $table->string('house_flat_building', 180)->nullable()->after('phone');
                }
                if (! Schema::hasColumn('customer_addresses', 'street_road')) {
                    $table->string('street_road', 180)->nullable()->after('house_flat_building');
                }
                if (! Schema::hasColumn('customer_addresses', 'area_locality')) {
                    $table->string('area_locality', 180)->nullable()->after('street_road');
                }
                if (! Schema::hasColumn('customer_addresses', 'additional_instructions')) {
                    $table->string('additional_instructions', 300)->nullable()->after('landmark');
                }
                if (! Schema::hasColumn('customer_addresses', 'city_id')) {
                    $table->foreignId('city_id')->nullable()->after('pincode')->constrained('cities')->nullOnDelete();
                }
                if (! Schema::hasColumn('customer_addresses', 'is_gps_verified')) {
                    $table->boolean('is_gps_verified')->default(false)->after('longitude');
                }
                if (! Schema::hasColumn('customer_addresses', 'coverage_status')) {
                    $table->string('coverage_status', 32)->default('unverified')->after('is_gps_verified');
                }
            });
        }

        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                if (! Schema::hasColumn('bookings', 'customer_address_id')) {
                    $table->foreignId('customer_address_id')
                        ->nullable()
                        ->after('customer_id')
                        ->constrained('customer_addresses')
                        ->nullOnDelete();
                }
                if (! Schema::hasColumn('bookings', 'estimated_duration_mins')) {
                    $table->unsignedSmallInteger('estimated_duration_mins')->default(60)->after('scheduled_time');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                if (Schema::hasColumn('bookings', 'customer_address_id')) {
                    $table->dropConstrainedForeignId('customer_address_id');
                }
                if (Schema::hasColumn('bookings', 'estimated_duration_mins')) {
                    $table->dropColumn('estimated_duration_mins');
                }
            });
        }

        if (Schema::hasTable('customer_addresses')) {
            Schema::table('customer_addresses', function (Blueprint $table): void {
                if (Schema::hasColumn('customer_addresses', 'city_id')) {
                    $table->dropConstrainedForeignId('city_id');
                }
                foreach ([
                    'coverage_status',
                    'is_gps_verified',
                    'additional_instructions',
                    'area_locality',
                    'street_road',
                    'house_flat_building',
                    'address_type',
                ] as $col) {
                    if (Schema::hasColumn('customer_addresses', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
