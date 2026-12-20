<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscription_plans', 'user_type')) {
                $table->string('user_type', 20)->default('customer')->after('slug');
                $table->index('user_type');
            }

            if (! Schema::hasColumn('subscription_plans', 'is_featured_plan')) {
                $table->boolean('is_featured_plan')->default(false)->after('is_free_default');
            }

            if (! Schema::hasColumn('subscription_plans', 'featured_badge')) {
                $table->boolean('featured_badge')->default(false)->after('booking_priority');
            }

            if (! Schema::hasColumn('subscription_plans', 'premium_badge')) {
                $table->boolean('premium_badge')->default(false)->after('featured_badge');
            }

            if (! Schema::hasColumn('subscription_plans', 'profile_visibility_boost')) {
                $table->boolean('profile_visibility_boost')->default(false)->after('premium_badge');
            }

            if (! Schema::hasColumn('subscription_plans', 'search_priority')) {
                $table->boolean('search_priority')->default(false)->after('profile_visibility_boost');
            }
        });

        // Backfill all existing plans explicitly to customer
        DB::table('subscription_plans')->whereNull('user_type')->update(['user_type' => 'customer']);

        if (! Schema::hasTable('partner_subscriptions')) {
            Schema::create('partner_subscriptions', function (Blueprint $table): void {
                $table->id();
                $table->string('subscription_number', 40)->unique();
                $table->foreignId('partner_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
                $table->string('status', 30)->index();
                $table->decimal('price_snapshot', 10, 2)->default(0);
                $table->string('billing_interval_snapshot', 30)->default('custom');
                $table->unsignedInteger('duration_days_snapshot')->default(30);
                $table->boolean('featured_badge_snapshot')->default(false);
                $table->boolean('premium_badge_snapshot')->default(false);
                $table->boolean('profile_visibility_boost_snapshot')->default(false);
                $table->boolean('search_priority_snapshot')->default(false);
                $table->boolean('booking_priority_snapshot')->default(false);
                $table->string('activation_source', 30)->default('online');
                $table->text('manual_reason')->nullable();
                $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('deactivated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('auto_renew')->default(false);
                $table->timestamp('deactivated_at')->nullable();
                $table->text('deactivation_reason')->nullable();
                $table->timestamp('expired_at')->nullable();
                $table->foreignId('renewed_from_id')->nullable()->constrained('partner_subscriptions')->nullOnDelete();
                $table->json('metadata')->nullable();
                $table->timestamps();

                $table->index(['partner_id', 'status']);
                $table->index(['status', 'ends_at']);
            });
        }

        Schema::table('payments', function (Blueprint $table): void {
            if (! Schema::hasColumn('payments', 'partner_subscription_id')) {
                $table->foreignId('partner_subscription_id')
                    ->nullable()
                    ->after('customer_subscription_id')
                    ->constrained('partner_subscriptions')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            if (Schema::hasColumn('payments', 'partner_subscription_id')) {
                $table->dropConstrainedForeignId('partner_subscription_id');
            }
        });

        Schema::dropIfExists('partner_subscriptions');

        Schema::table('subscription_plans', function (Blueprint $table): void {
            foreach ([
                'search_priority',
                'profile_visibility_boost',
                'premium_badge',
                'featured_badge',
                'is_featured_plan',
            ] as $col) {
                if (Schema::hasColumn('subscription_plans', $col)) {
                    $table->dropColumn($col);
                }
            }

            if (Schema::hasColumn('subscription_plans', 'user_type')) {
                $table->dropIndex(['user_type']);
                $table->dropColumn('user_type');
            }
        });
    }
};
