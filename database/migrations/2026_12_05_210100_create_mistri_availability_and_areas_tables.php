<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mistri_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_of_week'); // 0=Sunday .. 6=Saturday
            $table->time('start_time');
            $table->time('end_time');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['mistri_profile_id', 'day_of_week', 'is_active'], 'mistri_availabilities_profile_day_idx');
        });

        Schema::create('mistri_unavailable_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('reason', 255)->nullable();
            $table->timestamps();

            $table->index(['mistri_profile_id', 'start_date', 'end_date'], 'mistri_unavailable_dates_range_idx');
        });

        Schema::create('cities', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('district', 120)->nullable();
            $table->string('state', 120);
            $table->string('slug', 150)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('service_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('city_id')->constrained('cities')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('pincode', 12)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('radius_km', 5, 2)->default(5.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['city_id', 'is_active']);
            $table->index('pincode');
        });

        Schema::create('mistri_service_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
            $table->foreignId('service_area_id')->constrained('service_areas')->cascadeOnDelete();
            $table->decimal('radius_km', 5, 2)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->unique(['mistri_profile_id', 'service_area_id'], 'mistri_service_areas_profile_area_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mistri_service_areas');
        Schema::dropIfExists('service_areas');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('mistri_unavailable_dates');
        Schema::dropIfExists('mistri_availabilities');
    }
};
