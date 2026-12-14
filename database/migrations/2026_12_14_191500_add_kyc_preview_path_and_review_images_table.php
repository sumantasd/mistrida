<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('mistri_documents') && ! Schema::hasColumn('mistri_documents', 'preview_path')) {
            Schema::table('mistri_documents', function (Blueprint $table): void {
                $table->string('preview_path', 500)->nullable()->after('file_path');
            });
        }

        if (! Schema::hasTable('review_images')) {
            Schema::create('review_images', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('review_id')->constrained('reviews')->cascadeOnDelete();
                $table->string('disk', 32)->default('public');
                $table->string('image_path', 500);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['review_id', 'sort_order']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_images');

        if (Schema::hasTable('mistri_documents') && Schema::hasColumn('mistri_documents', 'preview_path')) {
            Schema::table('mistri_documents', function (Blueprint $table): void {
                $table->dropColumn('preview_path');
            });
        }
    }
};
