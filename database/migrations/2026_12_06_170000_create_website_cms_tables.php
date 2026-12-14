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
        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->longText('content')->nullable();
            $table->text('excerpt')->nullable();
            $table->string('featured_image_path', 500)->nullable();
            $table->string('status', 20)->default('draft');
            $table->string('seo_title', 200)->nullable();
            $table->string('meta_description', 500)->nullable();
            $table->string('meta_keywords', 500)->nullable();
            $table->string('canonical_url', 500)->nullable();
            $table->string('og_title', 200)->nullable();
            $table->string('og_description', 500)->nullable();
            $table->string('og_image_path', 500)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'published_at'], 'cms_pages_status_pub_idx');
        });

        Schema::create('cms_homepage_sections', function (Blueprint $table) {
            $table->id();
            $table->string('section_key', 60)->unique();
            $table->string('title', 200);
            $table->text('subtitle')->nullable();
            $table->string('badge_text', 120)->nullable();
            $table->string('cta_label', 120)->nullable();
            $table->string('cta_url', 500)->nullable();
            $table->string('secondary_cta_label', 120)->nullable();
            $table->string('secondary_cta_url', 500)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->json('draft_payload')->nullable();
            $table->json('published_payload')->nullable();
            $table->string('status', 20)->default('published');
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->index(['is_enabled', 'display_order'], 'cms_home_enabled_order_idx');
        });

        Schema::create('cms_navigation_items', function (Blueprint $table) {
            $table->id();
            $table->string('location', 30)->default('header');
            $table->foreignId('parent_id')->nullable()->constrained('cms_navigation_items')->cascadeOnDelete();
            $table->string('label', 120);
            $table->string('url', 500);
            $table->boolean('is_external')->default(false);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_cta')->default(false);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();

            $table->index(['location', 'is_visible', 'display_order'], 'cms_nav_loc_vis_order_idx');
        });

        Schema::create('cms_media_assets', function (Blueprint $table) {
            $table->id();
            $table->string('file_name', 255);
            $table->string('disk', 30)->default('public');
            $table->string('file_path', 500)->unique();
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('alt_text', 255)->nullable();
            $table->string('caption', 500)->nullable();
            $table->string('folder', 60)->default('general');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['folder', 'created_at'], 'cms_media_folder_created_idx');
        });

        Schema::create('contact_inquiries', function (Blueprint $table) {
            $table->id();
            $table->string('inquiry_number', 40)->unique();
            $table->string('name', 120);
            $table->string('email', 160);
            $table->string('phone', 30)->nullable();
            $table->string('subject', 200);
            $table->text('message');
            $table->string('status', 30)->default('new');
            $table->text('admin_notes')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'contact_inq_status_created_idx');
        });

        Schema::table('promotional_banners', function (Blueprint $table) {
            $table->string('subtitle', 300)->nullable()->after('title');
            $table->string('cta_text', 100)->nullable()->after('target_url');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->boolean('is_featured_testimonial')->default(false)->after('status');
            $table->unsignedInteger('testimonial_order')->default(0)->after('is_featured_testimonial');
            $table->index(['status', 'is_featured_testimonial', 'testimonial_order'], 'reviews_testimonial_idx');
        });

        $permissions = [
            'website.view',
            'website.manage',
            'website.publish',
            'website.media.manage',
            'website.seo.manage',
            'website.inquiries.manage',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach (['super_admin', 'admin'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role) {
                $role->givePermissionTo($permissions);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Forward-only migration policy; no destructive rollback.
    }
};
