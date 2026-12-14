<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->string('name', 150);
            $table->string('slug', 180)->unique();
            $table->text('description')->nullable();
            $table->string('icon_path', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['parent_id', 'is_active', 'sort_order']);
        });

        Schema::create('mistri_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
            $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['mistri_profile_id', 'service_category_id'], 'mistri_categories_profile_category_unique');
        });

        Schema::create('skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->constrained('service_categories')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('slug', 180)->unique();
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['service_category_id', 'is_active']);
        });

        Schema::create('mistri_skills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mistri_profile_id')->constrained('mistri_profiles')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->string('proficiency_level', 30)->default('intermediate');
            $table->unsignedTinyInteger('experience_years')->default(0);
            $table->boolean('is_verified_claim')->default(false);
            $table->timestamps();

            $table->unique(['mistri_profile_id', 'skill_id'], 'mistri_skills_profile_skill_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mistri_skills');
        Schema::dropIfExists('skills');
        Schema::dropIfExists('mistri_categories');
        Schema::dropIfExists('service_categories');
    }
};
