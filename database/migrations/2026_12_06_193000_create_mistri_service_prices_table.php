<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mistri_service_prices')) {
            Schema::create('mistri_service_prices', function (Blueprint $table) {
                $table->id();
                $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
                $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
                $table->decimal('price', 10, 2);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->unique(['mistri_profile_id', 'service_id'], 'mistri_service_prices_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mistri_service_prices');
    }
};
