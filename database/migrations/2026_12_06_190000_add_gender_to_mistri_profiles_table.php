<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('mistri_profiles', 'gender')) {
            Schema::table('mistri_profiles', function (Blueprint $table) {
                $table->string('gender', 20)->nullable()->after('provider_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('mistri_profiles', 'gender')) {
            Schema::table('mistri_profiles', function (Blueprint $table) {
                $table->dropColumn('gender');
            });
        }
    }
};
