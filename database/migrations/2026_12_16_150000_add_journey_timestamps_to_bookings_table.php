<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                if (! Schema::hasColumn('bookings', 'journey_started_at')) {
                    $table->timestamp('journey_started_at')->nullable()->after('confirmed_at');
                }
                if (! Schema::hasColumn('bookings', 'arrived_at')) {
                    $table->timestamp('arrived_at')->nullable()->after('journey_started_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bookings')) {
            Schema::table('bookings', function (Blueprint $table): void {
                if (Schema::hasColumn('bookings', 'arrived_at')) {
                    $table->dropColumn('arrived_at');
                }
                if (Schema::hasColumn('bookings', 'journey_started_at')) {
                    $table->dropColumn('journey_started_at');
                }
            });
        }
    }
};
