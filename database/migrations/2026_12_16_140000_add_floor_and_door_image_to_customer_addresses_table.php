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
                if (! Schema::hasColumn('customer_addresses', 'floor')) {
                    $table->string('floor', 60)->nullable()->after('house_flat_building');
                }
                if (! Schema::hasColumn('customer_addresses', 'door_image_path')) {
                    $table->string('door_image_path', 255)->nullable()->after('additional_instructions');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('customer_addresses')) {
            Schema::table('customer_addresses', function (Blueprint $table): void {
                if (Schema::hasColumn('customer_addresses', 'door_image_path')) {
                    $table->dropColumn('door_image_path');
                }
                if (Schema::hasColumn('customer_addresses', 'floor')) {
                    $table->dropColumn('floor');
                }
            });
        }
    }
};
