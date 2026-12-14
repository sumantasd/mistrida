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
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('code', 50)->unique();
            $table->text('description')->nullable();
            $table->string('offer_type', 20); // percentage, fixed
            $table->decimal('discount_value', 10, 2);
            $table->decimal('min_booking_amount', 10, 2)->default(0.00);
            $table->decimal('max_discount_amount', 10, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->unsignedInteger('redemption_count')->default(0);
            $table->json('applicable_category_ids')->nullable();
            $table->json('applicable_service_ids')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'starts_at', 'expires_at'], 'offers_active_window_idx');
        });

        Schema::create('offer_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained('offers')->restrictOnDelete();
            $table->foreignId('customer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('coupon_code_snapshot', 50);
            $table->string('offer_type_snapshot', 20);
            $table->decimal('discount_value_snapshot', 10, 2);
            $table->decimal('original_amount', 10, 2);
            $table->decimal('discount_amount', 10, 2);
            $table->decimal('final_amount', 10, 2);
            $table->string('status', 20)->default('applied'); // applied, released
            $table->timestamp('released_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['offer_id', 'booking_id'], 'offer_booking_unique');
            $table->index(['offer_id', 'customer_id', 'status'], 'offer_customer_status_idx');
        });

        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('campaign_type', 40)->default('in_app');
            $table->foreignId('offer_id')->nullable()->constrained('offers')->nullOnDelete();
            $table->string('target_audience', 40)->default('all_customers');
            $table->json('target_user_ids')->nullable();
            $table->string('status', 30)->default('draft'); // draft, scheduled, active, completed, cancelled
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('notifications_sent_count')->default(0);
            $table->timestamp('last_dispatched_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('promotional_banners', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->string('image_path', 500);
            $table->string('mobile_image_path', 500)->nullable();
            $table->string('target_url', 500)->nullable();
            $table->string('display_position', 50)->default('home_top');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'display_position', 'sort_order'], 'banners_pos_order_idx');
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignId('offer_id')->nullable()->after('service_area_id')->constrained('offers')->nullOnDelete();
            $table->string('coupon_code_snapshot', 50)->nullable()->after('addons_total_snapshot');
            $table->decimal('discount_amount_snapshot', 10, 2)->default(0.00)->after('coupon_code_snapshot');
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = ['offers.view', 'offers.manage', 'campaigns.manage', 'banners.manage'];
        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        foreach (['super_admin', 'admin'] as $roleName) {
            if ($role = Role::where('name', $roleName)->where('guard_name', 'web')->first()) {
                $role->givePermissionTo($permissions);
            }
        }
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('offer_id');
            $table->dropColumn(['coupon_code_snapshot', 'discount_amount_snapshot']);
        });

        Schema::dropIfExists('promotional_banners');
        Schema::dropIfExists('marketing_campaigns');
        Schema::dropIfExists('offer_redemptions');
        Schema::dropIfExists('offers');
    }
};
