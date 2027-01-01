<?php

use App\Models\CmsPage;
use App\Models\SystemSetting;
use App\Services\Admin\WebsiteCmsService;
use App\Services\BusinessContactService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cms_pages') || ! CmsPage::query()->exists()) {
            return;
        }

        $contentMap = [
            'privacy-policy' => WebsiteCmsService::defaultPrivacyPolicyContent(),
            'terms-and-conditions' => WebsiteCmsService::defaultTermsAndConditionsContent(),
            'cancellation-and-refund-policy' => WebsiteCmsService::defaultCancellationAndRefundContent(),
            'payment-policy' => WebsiteCmsService::defaultPaymentPolicyContent(),
            'service-delivery-policy' => WebsiteCmsService::defaultServiceDeliveryPolicyContent(),
            'mistri-partner-terms' => WebsiteCmsService::defaultPartnerTermsContent(),
            'user-agreement' => WebsiteCmsService::defaultUserAgreementContent(),
            'disclaimer' => WebsiteCmsService::defaultDisclaimerContent(),
            'cookie-policy' => WebsiteCmsService::defaultCookiePolicyContent(),
            'grievance-redressal-policy' => WebsiteCmsService::defaultGrievanceRedressalContent(),
            'contact-and-legal-information' => WebsiteCmsService::defaultContactAndLegalContent(),
            'safety-and-misconduct-policy' => WebsiteCmsService::defaultSafetyAndMisconductContent(),
        ];

        $effectiveAt = '2027-01-01 00:00:00';

        foreach (WebsiteCmsService::LEGAL_PAGES as $slug => $meta) {
            CmsPage::withTrashed()->updateOrCreate(
                ['slug' => $slug],
                [
                    'title' => $meta['title'],
                    'content' => $contentMap[$slug],
                    'status' => 'published',
                    'seo_title' => "{$meta['title']} | Mistri Da",
                    'meta_description' => $meta['meta'],
                    'published_at' => $effectiveAt,
                    'deleted_at' => null,
                ]
            );
        }

        // Remove legacy duplicate partner-terms-and-conditions row if present
        CmsPage::withTrashed()->where('slug', 'partner-terms-and-conditions')->forceDelete();

        if (Schema::hasTable('system_settings')) {
            SystemSetting::query()
                ->where('key', 'website.contact_address')
                ->where('value', 'like', '%Lana%')
                ->update(['value' => '2 No. Rathdanga Muchipara Lane, Rathtala Busstand, Ranaghat, Nadia, West Bengal, India – PIN 741201']);

            SystemSetting::query()
                ->where('group', BusinessContactService::SETTING_GROUP)
                ->where('key', 'address_line')
                ->where('value', 'like', '%Lana%')
                ->update(['value' => '2 No. Rathdanga Muchipara Lane']);

            app(BusinessContactService::class)->forgetCache();
        }
    }

    public function down(): void
    {
        // Non-destructive data sync migration; do not delete published legal pages on rollback.
    }
};
