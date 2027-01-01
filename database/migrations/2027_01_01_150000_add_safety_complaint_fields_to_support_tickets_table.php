<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            if (! Schema::hasColumn('support_tickets', 'complaint_code')) {
                $table->string('complaint_code', 40)->nullable()->unique()->after('ticket_number');
            }
            if (! Schema::hasColumn('support_tickets', 'is_safety_complaint')) {
                $table->boolean('is_safety_complaint')->default(false)->index()->after('complaint_code');
            }
            if (! Schema::hasColumn('support_tickets', 'reported_user_id')) {
                $table->foreignId('reported_user_id')->nullable()->after('booking_id')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('support_tickets', 'reported_user_type')) {
                $table->string('reported_user_type', 20)->nullable()->after('reported_user_id');
            }
            if (! Schema::hasColumn('support_tickets', 'safety_status')) {
                $table->string('safety_status', 40)->nullable()->index()->after('status');
            }
            if (! Schema::hasColumn('support_tickets', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('resolution_notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            if (Schema::hasColumn('support_tickets', 'reported_user_id')) {
                $table->dropConstrainedForeignId('reported_user_id');
            }
            foreach (['complaint_code', 'is_safety_complaint', 'reported_user_type', 'safety_status', 'idempotency_key'] as $col) {
                if (Schema::hasColumn('support_tickets', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
