<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignId('preferred_city_id')
                ->nullable()
                ->after('avatar_path')
                ->constrained('cities')
                ->nullOnDelete();
            $table->string('preferred_location_label', 120)
                ->nullable()
                ->after('preferred_city_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('preferred_city_id');
            $table->dropColumn('preferred_location_label');
        });
    }
};
