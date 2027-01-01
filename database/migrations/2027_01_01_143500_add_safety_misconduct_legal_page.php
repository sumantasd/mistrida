<?php

use App\Models\CmsPage;
use App\Services\Admin\WebsiteCmsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cms_pages') || ! CmsPage::query()->exists()) {
            return;
        }

        $meta = WebsiteCmsService::LEGAL_PAGES['safety-and-misconduct-policy'];

        CmsPage::withTrashed()->updateOrCreate(
            ['slug' => 'safety-and-misconduct-policy'],
            [
                'title' => $meta['title'],
                'content' => WebsiteCmsService::defaultSafetyAndMisconductContent(),
                'status' => 'published',
                'seo_title' => "{$meta['title']} | Mistri Da",
                'meta_description' => $meta['meta'],
                'published_at' => '2027-01-01 00:00:00',
                'deleted_at' => null,
            ]
        );
    }

    public function down(): void
    {
        // Non-destructive sync migration.
    }
};
