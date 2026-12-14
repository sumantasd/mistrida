<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('service_categories')->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('service_categories')->nullOnDelete();
            $table->string('name', 200);
            $table->string('slug', 220)->unique();
            $table->string('short_description', 500)->nullable();
            $table->text('description')->nullable();
            $table->string('pricing_type', 30)->default('fixed');
            $table->decimal('base_price', 10, 2)->default(0.00);
            $table->decimal('min_price', 10, 2)->nullable();
            $table->decimal('max_price', 10, 2)->nullable();
            $table->decimal('inspection_fee', 10, 2)->default(0.00);
            $table->unsignedSmallInteger('estimated_duration_mins')->nullable();
            $table->unsignedSmallInteger('warranty_days')->default(0);
            $table->string('image_path', 500)->nullable();
            $table->json('gallery_paths')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['category_id', 'is_active', 'sort_order'], 'services_category_active_sort_idx');
            $table->index(['subcategory_id', 'is_active'], 'services_subcategory_active_idx');
            $table->index(['is_featured', 'is_active'], 'services_featured_active_idx');
        });

        Schema::create('service_pricing_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('old_pricing_type', 30)->nullable();
            $table->string('new_pricing_type', 30);
            $table->decimal('old_base_price', 10, 2)->nullable();
            $table->decimal('new_base_price', 10, 2);
            $table->decimal('old_min_price', 10, 2)->nullable();
            $table->decimal('new_min_price', 10, 2)->nullable();
            $table->decimal('old_max_price', 10, 2)->nullable();
            $table->decimal('new_max_price', 10, 2)->nullable();
            $table->decimal('old_inspection_fee', 10, 2)->nullable();
            $table->decimal('new_inspection_fee', 10, 2)->default(0.00);
            $table->boolean('is_active')->default(true);
            $table->string('notes', 255)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['service_id', 'created_at']);
        });

        Schema::create('service_addons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 180)->unique();
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('service_addon_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained('services')->cascadeOnDelete();
            $table->foreignId('service_addon_id')->constrained('service_addons')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['service_id', 'service_addon_id'], 'service_addon_unique');
        });

        Schema::create('service_faqs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_category_id')->nullable()->constrained('service_categories')->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained('services')->cascadeOnDelete();
            $table->string('question', 500);
            $table->text('answer');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['service_category_id', 'is_active', 'sort_order'], 'service_faqs_cat_idx');
            $table->index(['service_id', 'is_active', 'sort_order'], 'service_faqs_srv_idx');
        });

        // Idempotently ensure new Phase 2.6 permissions exist for seeded admin/super_admin roles
        $newPerms = ['services.manage', 'service_categories.manage', 'service_pricing.manage'];
        foreach ($newPerms as $permName) {
            Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
        }
        foreach (['super_admin', 'admin'] as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role !== null) {
                $role->givePermissionTo($newPerms);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('service_faqs');
        Schema::dropIfExists('service_addon_assignments');
        Schema::dropIfExists('service_addons');
        Schema::dropIfExists('service_pricing_histories');
        Schema::dropIfExists('services');
    }
};
