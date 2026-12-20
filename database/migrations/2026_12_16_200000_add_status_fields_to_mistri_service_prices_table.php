<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mistri_service_prices', function (Blueprint $table): void {
            if (! Schema::hasColumn('mistri_service_prices', 'status')) {
                $table->string('status', 20)->default('approved')->after('is_active');
            }
            if (! Schema::hasColumn('mistri_service_prices', 'status_reason')) {
                $table->string('status_reason', 300)->nullable()->after('status');
            }
            if (! Schema::hasColumn('mistri_service_prices', 'disabled_at')) {
                $table->timestamp('disabled_at')->nullable()->after('status_reason');
            }
            if (! Schema::hasColumn('mistri_service_prices', 'disabled_by')) {
                $table->foreignId('disabled_by')->nullable()->after('disabled_at')->constrained('users')->nullOnDelete();
            }
        });

        DB::table('mistri_service_prices')
            ->where('is_active', false)
            ->where('status', 'approved')
            ->update(['status' => 'disabled']);
    }

    public function down(): void
    {
        Schema::table('mistri_service_prices', function (Blueprint $table): void {
            if (Schema::hasColumn('mistri_service_prices', 'disabled_by')) {
                $table->dropConstrainedForeignId('disabled_by');
            }
            foreach (['disabled_at', 'status_reason', 'status'] as $col) {
                if (Schema::hasColumn('mistri_service_prices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
