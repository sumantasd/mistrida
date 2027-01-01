<?php

namespace App\Livewire\Admin\Website;

use App\Models\CmsHomepageSection;
use App\Models\CmsMediaAsset;
use App\Models\CmsNavigationItem;
use App\Models\CmsPage;
use App\Models\ContactInquiry;
use App\Models\PromotionalBanner;
use App\Models\Review;
use App\Services\Admin\OffersMarketingService;
use App\Services\Admin\WebsiteCmsService;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'tab')]
    public string $activeTab = 'dashboard';

    // Homepage section editor
    public ?int $editingSectionId = null;
    public string $secTitle = '';
    public string $secSubtitle = '';
    public string $secBadge = '';
    public string $secCtaLabel = '';
    public string $secCtaUrl = '';
    public bool $secEnabled = true;
    public string $secOrder = '1';

    // Page editor
    public ?int $editingPageId = null;
    public string $pageTitle = '';
    public string $pageSlug = '';
    public string $pageExcerpt = '';
    public string $pageContent = '';
    public string $pageStatus = 'draft';
    public string $pageSeoTitle = '';
    public string $pageMetaDesc = '';
    public $pageHeroImage = null;

    // Navigation / Footer link editor
    public ?int $editingNavId = null;
    public string $navLocation = 'header';
    public ?string $navParentId = null;
    public string $navLabel = '';
    public string $navUrl = '';
    public bool $navExternal = false;
    public bool $navVisible = true;
    public bool $navCta = false;
    public string $navOrder = '1';

    // Banner form
    public string $bannerTitle = '';
    public string $bannerSubtitle = '';
    public string $bannerTargetUrl = '';
    public string $bannerCtaText = '';
    public string $bannerPosition = 'home_hero';
    public string $bannerOrder = '1';
    public $bannerImage = null;

    // Media upload
    public string $mediaSearch = '';
    public string $mediaFolder = 'general';
    public string $mediaAlt = '';
    public $mediaFile = null;

    // Inquiry management
    public string $inquirySearch = '';
    public string $inquiryStatusFilter = '';
    public ?int $selectedInquiryId = null;
    public string $inquiryStatus = 'in_progress';
    public string $inquiryNotes = '';

    // Website & Header settings
    public string $siteName = 'Mistri Da';
    public string $tagline = '';
    public string $logoPath = '';
    public string $mobileLogoPath = '';
    public $primaryLogoFile = null;
    public $mobileLogoFile = null;
    public int $logoHeightPx = 44;
    public string $logoDestinationUrl = '/';
    public string $footerDescription = '';
    public string $companyName = 'Mistrida Technologies';
    public string $contactEmail = '';
    public string $contactPhone = '';
    public string $contactAddress = '';
    public string $contactPinCode = '';
    public string $websiteUrl = 'https://mistrida.com';
    public string $grievanceOfficerName = '';
    public string $grievanceOfficerDesignation = '';
    public string $facebookUrl = '';
    public bool $facebookVisible = true;
    public string $instagramUrl = '';
    public bool $instagramVisible = true;
    public string $youtubeUrl = '';
    public bool $youtubeVisible = true;
    public string $linkedinUrl = '';
    public bool $linkedinVisible = true;
    public string $xUrl = '';
    public bool $xVisible = true;
    public string $copyrightText = '';
    public string $timezone = 'Asia/Kolkata';
    public string $locale = 'en';
    public bool $maintenanceMode = false;

    public bool $headerEnabled = true;
    public bool $headerSticky = true;
    public bool $headerTopbarVisible = true;
    public bool $headerMainNavVisible = true;
    public bool $headerServicesMegaMenu = true;

    public bool $locationSelectorVisible = true;
    public bool $locationGpsEnabled = true;
    public bool $locationManualEnabled = true;
    public string $locationDefaultCity = '';

    public bool $topbarTrackBookingVisible = true;
    public string $topbarTrackBookingLabel = 'Track Booking';
    public string $topbarTrackBookingUrl = '/customer/dashboard';
    public bool $topbarHelpVisible = true;
    public string $topbarHelpLabel = 'Help & Support';
    public string $topbarHelpUrl = '/contact';
    public bool $topbarPartnerVisible = true;
    public string $topbarPartnerLabel = 'Become a Mistri';
    public string $topbarPartnerUrl = '/partner';

    public bool $searchEnabled = true;
    public string $searchPlaceholder = 'Search categories, subcategories, or services...';
    public int $searchLimit = 8;

    public bool $loginVisible = true;
    public string $loginLabel = 'Login';
    public bool $registerVisible = true;
    public string $registerLabel = 'Register';

    // Footer settings
    public bool $footerEnabled = true;
    public string $footerLogoPath = '';
    public $footerLogoFile = null;
    public bool $footerServicesVisible = true;
    public int $footerServicesLimit = 4;
    public bool $footerInquiryVisible = true;
    public string $footerInquiryHeading = 'Need Assistance?';
    public string $footerInquiryDescription = '';
    public string $footerInquiryCtaLabel = 'Send an Inquiry';
    public string $footerInquiryCtaUrl = '/contact';
    public bool $footerLegalVisible = true;
    public bool $footerLegalHeadingVisible = true;
    public bool $footerLegalPrivacyVisible = true;
    public string $footerLegalPrivacyLabel = 'Privacy Policy';
    public string $footerLegalPrivacySlug = 'privacy-policy';
    public int $footerLegalPrivacyOrder = 1;
    public bool $footerLegalTermsVisible = true;
    public string $footerLegalTermsLabel = 'Terms & Conditions';
    public string $footerLegalTermsSlug = 'terms-and-conditions';
    public int $footerLegalTermsOrder = 2;
    public bool $footerLegalRefundVisible = true;
    public string $footerLegalRefundLabel = 'Cancellation & Refund Policy';
    public string $footerLegalRefundSlug = 'cancellation-and-refund-policy';
    public int $footerLegalRefundOrder = 3;
    public bool $footerSocialVisible = true;
    public string $footerSocialHeading = 'Follow Us';
    public bool $footerFacebookVisible = true;
    public bool $footerFacebookIconVisible = true;
    public int $footerFacebookOrder = 1;
    public bool $footerInstagramVisible = true;
    public bool $footerInstagramIconVisible = true;
    public int $footerInstagramOrder = 2;
    public bool $footerYoutubeVisible = true;
    public bool $footerYoutubeIconVisible = true;
    public int $footerYoutubeOrder = 3;
    public bool $footerLinkedinVisible = true;
    public bool $footerLinkedinIconVisible = true;
    public int $footerLinkedinOrder = 4;
    public bool $footerXVisible = true;
    public bool $footerXIconVisible = true;
    public int $footerXOrder = 5;
    public bool $footerWavesVisible = true;
    public bool $footerTrustVisible = true;
    public string $footerTrust1 = 'Secure Booking Experience';
    public string $footerTrust2 = 'Admin-Approved Partners';
    public string $footerTrust3 = 'Booking Status Updates';

    // App Promotion settings
    public bool $appPromoEnabled = true;
    public string $appPromoHeading = 'Get the Mistri Da App';
    public string $appPromoDescription = 'Book services, track your bookings, and explore verified local professionals from anywhere.';
    public string $appPromoImagePath = 'images/website/app-mockup.jpg';
    public $appPromoImageFile = null;
    public string $appPromoDownloadUrl = '';
    public string $appPromoButtonLabel = 'Download the App';
    public string $appPromoComingSoonLabel = 'Coming Soon';

    // SEO settings
    public string $seoDefaultTitle = '';
    public string $seoDefaultDesc = '';
    public string $seoDefaultKeywords = '';
    public string $seoRobotsTxt = '';

    public ?string $flashMessage = null;
    public ?string $errorMessage = null;

    public function mount(WebsiteCmsService $cms): void
    {
        $cms->ensureInitialContent();
        $ws = $cms->getWebsiteSettings();
        $this->siteName = $ws['site_name'];
        $this->tagline = $ws['tagline'];
        $this->logoPath = $ws['logo_path'];
        $this->mobileLogoPath = $ws['mobile_logo_path'];
        $this->logoHeightPx = (int) $ws['logo_height_px'];
        $this->logoDestinationUrl = $ws['logo_destination_url'];
        $this->footerDescription = $ws['footer_description'];
        $this->companyName = $ws['company_name'] ?? 'Mistrida Technologies';
        $this->contactEmail = $ws['contact_email'];
        $this->contactPhone = $ws['contact_phone'];
        $this->contactAddress = $ws['contact_address'];
        $this->contactPinCode = $ws['contact_pin_code'] ?? '';
        $this->websiteUrl = $ws['website_url'] ?? 'https://mistrida.com';
        $this->grievanceOfficerName = $ws['grievance_officer_name'] ?? '';
        $this->grievanceOfficerDesignation = $ws['grievance_officer_designation'] ?? '';
        $this->facebookUrl = $ws['facebook_url'];
        $this->facebookVisible = (bool) $ws['facebook_visible'];
        $this->instagramUrl = $ws['instagram_url'];
        $this->instagramVisible = (bool) $ws['instagram_visible'];
        $this->youtubeUrl = $ws['youtube_url'];
        $this->youtubeVisible = (bool) $ws['youtube_visible'];
        $this->linkedinUrl = $ws['linkedin_url'];
        $this->linkedinVisible = (bool) $ws['linkedin_visible'];
        $this->xUrl = $ws['x_url'];
        $this->xVisible = (bool) $ws['x_visible'];
        $this->copyrightText = $ws['copyright_text'];
        $this->timezone = $ws['timezone'];
        $this->locale = $ws['locale'];
        $this->maintenanceMode = (bool) $ws['maintenance_mode'];
        $this->headerEnabled = (bool) $ws['header_enabled'];
        $this->headerSticky = (bool) $ws['header_sticky'];
        $this->headerTopbarVisible = (bool) $ws['header_topbar_visible'];
        $this->headerMainNavVisible = (bool) $ws['header_main_nav_visible'];
        $this->headerServicesMegaMenu = (bool) $ws['header_services_mega_menu'];
        $this->locationSelectorVisible = (bool) $ws['location_selector_visible'];
        $this->locationGpsEnabled = (bool) $ws['location_gps_enabled'];
        $this->locationManualEnabled = (bool) $ws['location_manual_enabled'];
        $this->locationDefaultCity = $ws['location_default_city'];
        $this->topbarTrackBookingVisible = (bool) $ws['topbar_track_booking_visible'];
        $this->topbarTrackBookingLabel = $ws['topbar_track_booking_label'];
        $this->topbarTrackBookingUrl = $ws['topbar_track_booking_url'];
        $this->topbarHelpVisible = (bool) $ws['topbar_help_visible'];
        $this->topbarHelpLabel = $ws['topbar_help_label'];
        $this->topbarHelpUrl = $ws['topbar_help_url'];
        $this->topbarPartnerVisible = (bool) $ws['topbar_partner_visible'];
        $this->topbarPartnerLabel = $ws['topbar_partner_label'];
        $this->topbarPartnerUrl = $ws['topbar_partner_url'];
        $this->searchEnabled = (bool) $ws['search_enabled'];
        $this->searchPlaceholder = $ws['search_placeholder'];
        $this->searchLimit = (int) $ws['search_limit'];
        $this->loginVisible = (bool) $ws['login_visible'];
        $this->loginLabel = $ws['login_label'];
        $this->registerVisible = (bool) $ws['register_visible'];
        $this->registerLabel = $ws['register_label'];
        $this->footerEnabled = (bool) $ws['footer_enabled'];
        $this->footerLogoPath = $ws['footer_logo_path'];
        $this->footerServicesVisible = (bool) $ws['footer_services_visible'];
        $this->footerServicesLimit = (int) $ws['footer_services_limit'];
        $this->footerInquiryVisible = (bool) $ws['footer_inquiry_visible'];
        $this->footerInquiryHeading = $ws['footer_inquiry_heading'];
        $this->footerInquiryDescription = $ws['footer_inquiry_description'];
        $this->footerInquiryCtaLabel = $ws['footer_inquiry_cta_label'];
        $this->footerInquiryCtaUrl = $ws['footer_inquiry_cta_url'];
        $this->footerLegalVisible = (bool) $ws['footer_legal_visible'];
        $this->footerLegalHeadingVisible = (bool) $ws['footer_legal_heading_visible'];
        $this->footerLegalPrivacyVisible = (bool) $ws['footer_legal_privacy_visible'];
        $this->footerLegalPrivacyLabel = $ws['footer_legal_privacy_label'];
        $this->footerLegalPrivacySlug = $ws['footer_legal_privacy_slug'];
        $this->footerLegalPrivacyOrder = (int) $ws['footer_legal_privacy_order'];
        $this->footerLegalTermsVisible = (bool) $ws['footer_legal_terms_visible'];
        $this->footerLegalTermsLabel = $ws['footer_legal_terms_label'];
        $this->footerLegalTermsSlug = $ws['footer_legal_terms_slug'];
        $this->footerLegalTermsOrder = (int) $ws['footer_legal_terms_order'];
        $this->footerLegalRefundVisible = (bool) $ws['footer_legal_refund_visible'];
        $this->footerLegalRefundLabel = $ws['footer_legal_refund_label'];
        $this->footerLegalRefundSlug = $ws['footer_legal_refund_slug'];
        $this->footerLegalRefundOrder = (int) $ws['footer_legal_refund_order'];
        $this->footerSocialVisible = (bool) $ws['footer_social_visible'];
        $this->footerSocialHeading = $ws['footer_social_heading'];
        $this->footerFacebookVisible = (bool) $ws['footer_facebook_visible'];
        $this->footerFacebookIconVisible = (bool) $ws['footer_facebook_icon_visible'];
        $this->footerFacebookOrder = (int) $ws['footer_facebook_order'];
        $this->footerInstagramVisible = (bool) $ws['footer_instagram_visible'];
        $this->footerInstagramIconVisible = (bool) $ws['footer_instagram_icon_visible'];
        $this->footerInstagramOrder = (int) $ws['footer_instagram_order'];
        $this->footerYoutubeVisible = (bool) $ws['footer_youtube_visible'];
        $this->footerYoutubeIconVisible = (bool) $ws['footer_youtube_icon_visible'];
        $this->footerYoutubeOrder = (int) $ws['footer_youtube_order'];
        $this->footerLinkedinVisible = (bool) $ws['footer_linkedin_visible'];
        $this->footerLinkedinIconVisible = (bool) $ws['footer_linkedin_icon_visible'];
        $this->footerLinkedinOrder = (int) $ws['footer_linkedin_order'];
        $this->footerXVisible = (bool) $ws['footer_x_visible'];
        $this->footerXIconVisible = (bool) $ws['footer_x_icon_visible'];
        $this->footerXOrder = (int) $ws['footer_x_order'];
        $this->footerWavesVisible = (bool) $ws['footer_waves_visible'];
        $this->footerTrustVisible = (bool) $ws['footer_trust_visible'];
        $this->footerTrust1 = $ws['footer_trust_1'];
        $this->footerTrust2 = $ws['footer_trust_2'];
        $this->footerTrust3 = $ws['footer_trust_3'];
        $this->appPromoEnabled = (bool) $ws['app_promo_enabled'];
        $this->appPromoHeading = $ws['app_promo_heading'];
        $this->appPromoDescription = $ws['app_promo_description'];
        $this->appPromoImagePath = $ws['app_promo_image_path'];
        $this->appPromoDownloadUrl = $ws['app_promo_download_url'];
        $this->appPromoButtonLabel = $ws['app_promo_button_label'];
        $this->appPromoComingSoonLabel = $ws['app_promo_coming_soon_label'];

        $seo = $cms->getSeoSettings();
        $this->seoDefaultTitle = $seo['default_title'];
        $this->seoDefaultDesc = $seo['default_description'];
        $this->seoDefaultKeywords = $seo['default_keywords'];
        $this->seoRobotsTxt = $seo['robots_txt'];
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->flashMessage = null;
        $this->errorMessage = null;
        $this->resetPage();
    }

    public function editSection(int $id): void
    {
        $sec = CmsHomepageSection::query()->findOrFail($id);
        $this->editingSectionId = $sec->id;
        $this->secTitle = $sec->title;
        $this->secSubtitle = (string) ($sec->subtitle ?? '');
        $this->secBadge = (string) ($sec->badge_text ?? '');
        $this->secCtaLabel = (string) ($sec->cta_label ?? '');
        $this->secCtaUrl = (string) ($sec->cta_url ?? '');
        $this->secEnabled = (bool) $sec->is_enabled;
        $this->secOrder = (string) $sec->display_order;
    }

    public function saveSection(WebsiteCmsService $cms, bool $publish = false): void
    {
        $this->authorizeCms($publish ? ['website.publish', 'website.manage'] : ['website.manage']);
        $this->resetAlerts();
        try {
            if (! $this->editingSectionId) {
                return;
            }
            $sec = CmsHomepageSection::query()->findOrFail($this->editingSectionId);
            $cms->saveHomepageSection($sec, [
                'title' => $this->secTitle,
                'subtitle' => $this->secSubtitle,
                'badge_text' => $this->secBadge,
                'cta_label' => $this->secCtaLabel,
                'cta_url' => $this->secCtaUrl,
                'is_enabled' => $this->secEnabled,
                'display_order' => (int) $this->secOrder,
            ], auth()->user(), $publish);
            $this->flashMessage = $publish ? 'Homepage section saved & published.' : 'Homepage section saved as draft.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    public function editPage(int $id): void
    {
        $p = CmsPage::query()->findOrFail($id);
        $this->editingPageId = $p->id;
        $this->pageTitle = $p->title;
        $this->pageSlug = $p->slug;
        $this->pageExcerpt = (string) ($p->excerpt ?? '');
        $this->pageContent = (string) ($p->content ?? '');
        $this->pageStatus = $p->status;
        $this->pageSeoTitle = (string) ($p->seo_title ?? '');
        $this->pageMetaDesc = (string) ($p->meta_description ?? '');
        $this->pageHeroImage = null;
    }

    public function resetPageForm(): void
    {
        $this->editingPageId = null;
        $this->pageTitle = '';
        $this->pageSlug = '';
        $this->pageExcerpt = '';
        $this->pageContent = '';
        $this->pageStatus = 'draft';
        $this->pageSeoTitle = '';
        $this->pageMetaDesc = '';
        $this->pageHeroImage = null;
    }

    public function savePage(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            $page = $this->editingPageId ? CmsPage::query()->findOrFail($this->editingPageId) : null;
            $featuredPath = $page?->featured_image_path;
            if ($this->pageHeroImage !== null) {
                $asset = $cms->uploadMedia($this->pageHeroImage, [
                    'folder' => 'pages',
                    'alt_text' => $this->pageTitle ?: 'Page Hero Image',
                ], auth()->user());
                $featuredPath = $asset->file_path;
            }

            $saved = $cms->savePage([
                'title' => $this->pageTitle,
                'slug' => $this->pageSlug !== '' ? $this->pageSlug : $this->pageTitle,
                'excerpt' => $this->pageExcerpt,
                'featured_image_path' => $featuredPath,
                'content' => $this->pageContent,
                'status' => $this->pageStatus,
                'seo_title' => $this->pageSeoTitle,
                'meta_description' => $this->pageMetaDesc,
            ], auth()->user(), $page);
            $this->flashMessage = "Page '{$saved->title}' saved.";
            $this->resetPageForm();
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    public function togglePublishPage(int $id, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.publish', 'website.manage']);
        $page = CmsPage::query()->findOrFail($id);
        if ($page->status === 'published') {
            $cms->unpublishPage($page, auth()->user());
            $this->flashMessage = "Page '{$page->title}' moved to draft.";
        } else {
            $cms->publishPage($page, auth()->user());
            $this->flashMessage = "Page '{$page->title}' published.";
        }
    }

    public function deletePage(int $id, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $cms->deletePage(CmsPage::query()->findOrFail($id), auth()->user());
        $this->flashMessage = 'Page deleted.';
    }

    public function editNavItem(int $id): void
    {
        $item = CmsNavigationItem::query()->findOrFail($id);
        $this->editingNavId = $item->id;
        $this->navLocation = $item->location;
        $this->navParentId = $item->parent_id ? (string) $item->parent_id : null;
        $this->navLabel = $item->label;
        $this->navUrl = $item->url;
        $this->navExternal = (bool) $item->is_external;
        $this->navVisible = (bool) $item->is_visible;
        $this->navCta = (bool) $item->is_cta;
        $this->navOrder = (string) $item->display_order;
    }

    public function toggleNavVisible(int $id, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $item = CmsNavigationItem::query()->findOrFail($id);
        $cms->saveNavigationItem([
            'location' => $item->location,
            'parent_id' => $item->parent_id,
            'label' => $item->label,
            'url' => $item->url,
            'is_external' => $item->is_external,
            'is_visible' => ! $item->is_visible,
            'is_cta' => $item->is_cta,
            'display_order' => $item->display_order,
        ], auth()->user(), $item);
        $this->flashMessage = 'Navigation visibility updated.';
    }

    public function saveNavItem(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            $editing = $this->editingNavId ? CmsNavigationItem::query()->findOrFail($this->editingNavId) : null;
            $cms->saveNavigationItem([
                'location' => $this->activeTab === 'footer' ? ($this->navLocation === 'header' ? 'footer_quick' : $this->navLocation) : 'header',
                'parent_id' => $this->navParentId ? (int) $this->navParentId : null,
                'label' => $this->navLabel,
                'url' => $this->navUrl,
                'is_external' => $this->navExternal,
                'is_visible' => $this->navVisible,
                'is_cta' => $this->navCta,
                'display_order' => (int) $this->navOrder,
            ], auth()->user(), $editing);
            $this->reset(['editingNavId', 'navParentId', 'navLabel', 'navUrl']);
            $this->navExternal = false;
            $this->navVisible = true;
            $this->navCta = false;
            $this->navOrder = '1';
            $this->flashMessage = $editing ? 'Navigation item updated.' : 'Navigation item added.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    public function deleteNavItem(int $id, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $cms->deleteNavigationItem(CmsNavigationItem::query()->findOrFail($id), auth()->user());
        $this->flashMessage = 'Navigation item deleted.';
    }

    public function moveNavItem(int $id, string $direction, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $item = CmsNavigationItem::query()->findOrFail($id);
        $siblings = CmsNavigationItem::query()
            ->where('location', $item->location)
            ->where('parent_id', $item->parent_id)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->values();

        $index = $siblings->search(fn (CmsNavigationItem $s) => $s->id === $item->id);
        if ($index === false) {
            return;
        }

        $swapIndex = $direction === 'up' ? $index - 1 : $index + 1;
        if (! isset($siblings[$swapIndex])) {
            return;
        }

        $other = $siblings[$swapIndex];
        $itemOrder = $item->display_order;
        $otherOrder = $other->display_order;
        if ($itemOrder === $otherOrder) {
            $itemOrder = $index + 1;
            $otherOrder = $swapIndex + 1;
        }

        $item->update(['display_order' => $otherOrder]);
        $other->update(['display_order' => $itemOrder]);
        $this->flashMessage = 'Navigation order updated.';
    }

    public function saveBanner(OffersMarketingService $offersService): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            $offersService->saveBanner([
                'title' => $this->bannerTitle,
                'subtitle' => $this->bannerSubtitle,
                'target_url' => $this->bannerTargetUrl,
                'cta_text' => $this->bannerCtaText,
                'display_position' => $this->bannerPosition,
                'sort_order' => (int) $this->bannerOrder,
                'is_active' => true,
            ], auth()->user(), null, $this->bannerImage);
            $this->bannerTitle = '';
            $this->bannerSubtitle = '';
            $this->bannerImage = null;
            $this->flashMessage = 'Banner created.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    public function uploadMedia(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.media.manage', 'website.manage']);
        $this->resetAlerts();
        try {
            if (! $this->mediaFile) {
                throw ValidationException::withMessages(['file' => 'Select an image file first.']);
            }
            $cms->uploadMedia($this->mediaFile, [
                'folder' => $this->mediaFolder,
                'alt_text' => $this->mediaAlt,
            ], auth()->user());
            $this->mediaFile = null;
            $this->mediaAlt = '';
            $this->flashMessage = 'Media asset uploaded.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    public function deleteMedia(int $id, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.media.manage', 'website.manage']);
        $this->resetAlerts();
        try {
            $cms->deleteMedia(CmsMediaAsset::query()->findOrFail($id), auth()->user());
            $this->flashMessage = 'Media asset deleted.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    public function toggleTestimonial(int $reviewId, WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $review = Review::query()->findOrFail($reviewId);
        $cms->updateTestimonialDisplay($review, ! $review->is_featured_testimonial, (int) $review->testimonial_order, auth()->user());
        $this->flashMessage = 'Testimonial display updated.';
    }

    public function saveSeo(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.seo.manage', 'website.manage']);
        $cms->saveSeoSettings([
            'default_title' => $this->seoDefaultTitle,
            'default_description' => $this->seoDefaultDesc,
            'default_keywords' => $this->seoDefaultKeywords,
            'robots_txt' => $this->seoRobotsTxt,
        ], auth()->user());
        $this->flashMessage = 'SEO & robots.txt settings saved.';
    }

    public function selectInquiry(int $id): void
    {
        $inq = ContactInquiry::query()->findOrFail($id);
        $this->selectedInquiryId = $inq->id;
        $this->inquiryStatus = $inq->status;
        $this->inquiryNotes = (string) ($inq->admin_notes ?? '');
    }

    public function updateInquiry(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.inquiries.manage', 'website.manage']);
        if (! $this->selectedInquiryId) {
            return;
        }
        $inq = ContactInquiry::query()->findOrFail($this->selectedInquiryId);
        $cms->updateInquiry($inq, [
            'status' => $this->inquiryStatus,
            'admin_notes' => $this->inquiryNotes,
        ], auth()->user());
        $this->flashMessage = "Inquiry {$inq->inquiry_number} updated.";
    }

    public function saveSettings(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            if ($this->primaryLogoFile !== null) {
                $this->logoPath = $cms->uploadBrandLogo($this->primaryLogoFile, auth()->user(), 'primary');
                $this->primaryLogoFile = null;
            }
            if ($this->mobileLogoFile !== null) {
                $this->mobileLogoPath = $cms->uploadBrandLogo($this->mobileLogoFile, auth()->user(), 'mobile');
                $this->mobileLogoFile = null;
            }
            if ($this->footerLogoFile !== null) {
                $this->footerLogoPath = $cms->uploadBrandLogo($this->footerLogoFile, auth()->user(), 'footer');
                $this->footerLogoFile = null;
            }
            if ($this->appPromoImageFile !== null) {
                $this->appPromoImagePath = $cms->uploadBrandLogo($this->appPromoImageFile, auth()->user(), 'app-promo');
                $this->appPromoImageFile = null;
            }

            $cms->saveWebsiteSettings([
                'site_name' => $this->siteName,
                'tagline' => $this->tagline,
                'logo_path' => $this->logoPath,
                'mobile_logo_path' => $this->mobileLogoPath,
                'logo_height_px' => $this->logoHeightPx,
                'logo_destination_url' => $this->logoDestinationUrl,
                'footer_description' => $this->footerDescription,
                'company_name' => $this->companyName,
                'contact_email' => $this->contactEmail,
                'contact_phone' => $this->contactPhone,
                'contact_address' => $this->contactAddress,
                'contact_pin_code' => $this->contactPinCode,
                'website_url' => $this->websiteUrl,
                'grievance_officer_name' => $this->grievanceOfficerName,
                'grievance_officer_designation' => $this->grievanceOfficerDesignation,
                'facebook_url' => $this->facebookUrl,
                'facebook_visible' => $this->facebookVisible,
                'instagram_url' => $this->instagramUrl,
                'instagram_visible' => $this->instagramVisible,
                'youtube_url' => $this->youtubeUrl,
                'youtube_visible' => $this->youtubeVisible,
                'linkedin_url' => $this->linkedinUrl,
                'linkedin_visible' => $this->linkedinVisible,
                'x_url' => $this->xUrl,
                'x_visible' => $this->xVisible,
                'copyright_text' => $this->copyrightText,
                'timezone' => $this->timezone,
                'locale' => $this->locale,
                'maintenance_mode' => $this->maintenanceMode,
                'header_enabled' => $this->headerEnabled,
                'header_sticky' => $this->headerSticky,
                'header_topbar_visible' => $this->headerTopbarVisible,
                'header_main_nav_visible' => $this->headerMainNavVisible,
                'header_services_mega_menu' => $this->headerServicesMegaMenu,
                'location_selector_visible' => $this->locationSelectorVisible,
                'location_gps_enabled' => $this->locationGpsEnabled,
                'location_manual_enabled' => $this->locationManualEnabled,
                'location_default_city' => $this->locationDefaultCity,
                'topbar_track_booking_visible' => $this->topbarTrackBookingVisible,
                'topbar_track_booking_label' => $this->topbarTrackBookingLabel,
                'topbar_track_booking_url' => $this->topbarTrackBookingUrl,
                'topbar_help_visible' => $this->topbarHelpVisible,
                'topbar_help_label' => $this->topbarHelpLabel,
                'topbar_help_url' => $this->topbarHelpUrl,
                'topbar_partner_visible' => $this->topbarPartnerVisible,
                'topbar_partner_label' => $this->topbarPartnerLabel,
                'topbar_partner_url' => $this->topbarPartnerUrl,
                'search_enabled' => $this->searchEnabled,
                'search_placeholder' => $this->searchPlaceholder,
                'search_limit' => $this->searchLimit,
                'login_visible' => $this->loginVisible,
                'login_label' => $this->loginLabel,
                'register_visible' => $this->registerVisible,
                'register_label' => $this->registerLabel,
                'footer_enabled' => $this->footerEnabled,
                'footer_logo_path' => $this->footerLogoPath,
                'footer_services_visible' => $this->footerServicesVisible,
                'footer_services_limit' => $this->footerServicesLimit,
                'footer_inquiry_visible' => $this->footerInquiryVisible,
                'footer_inquiry_heading' => $this->footerInquiryHeading,
                'footer_inquiry_description' => $this->footerInquiryDescription,
                'footer_inquiry_cta_label' => $this->footerInquiryCtaLabel,
                'footer_inquiry_cta_url' => $this->footerInquiryCtaUrl,
                'footer_legal_visible' => $this->footerLegalVisible,
                'footer_legal_heading_visible' => $this->footerLegalHeadingVisible,
                'footer_legal_privacy_visible' => $this->footerLegalPrivacyVisible,
                'footer_legal_privacy_label' => $this->footerLegalPrivacyLabel,
                'footer_legal_privacy_slug' => $this->footerLegalPrivacySlug,
                'footer_legal_privacy_order' => $this->footerLegalPrivacyOrder,
                'footer_legal_terms_visible' => $this->footerLegalTermsVisible,
                'footer_legal_terms_label' => $this->footerLegalTermsLabel,
                'footer_legal_terms_slug' => $this->footerLegalTermsSlug,
                'footer_legal_terms_order' => $this->footerLegalTermsOrder,
                'footer_legal_refund_visible' => $this->footerLegalRefundVisible,
                'footer_legal_refund_label' => $this->footerLegalRefundLabel,
                'footer_legal_refund_slug' => $this->footerLegalRefundSlug,
                'footer_legal_refund_order' => $this->footerLegalRefundOrder,
                'footer_social_visible' => $this->footerSocialVisible,
                'footer_social_heading' => $this->footerSocialHeading,
                'footer_facebook_visible' => $this->footerFacebookVisible,
                'footer_facebook_icon_visible' => $this->footerFacebookIconVisible,
                'footer_facebook_order' => $this->footerFacebookOrder,
                'footer_instagram_visible' => $this->footerInstagramVisible,
                'footer_instagram_icon_visible' => $this->footerInstagramIconVisible,
                'footer_instagram_order' => $this->footerInstagramOrder,
                'footer_youtube_visible' => $this->footerYoutubeVisible,
                'footer_youtube_icon_visible' => $this->footerYoutubeIconVisible,
                'footer_youtube_order' => $this->footerYoutubeOrder,
                'footer_linkedin_visible' => $this->footerLinkedinVisible,
                'footer_linkedin_icon_visible' => $this->footerLinkedinIconVisible,
                'footer_linkedin_order' => $this->footerLinkedinOrder,
                'footer_x_visible' => $this->footerXVisible,
                'footer_x_icon_visible' => $this->footerXIconVisible,
                'footer_x_order' => $this->footerXOrder,
                'footer_waves_visible' => $this->footerWavesVisible,
                'footer_trust_visible' => $this->footerTrustVisible,
                'footer_trust_1' => $this->footerTrust1,
                'footer_trust_2' => $this->footerTrust2,
                'footer_trust_3' => $this->footerTrust3,
                'app_promo_enabled' => $this->appPromoEnabled,
                'app_promo_heading' => $this->appPromoHeading,
                'app_promo_description' => $this->appPromoDescription,
                'app_promo_image_path' => $this->appPromoImagePath,
                'app_promo_download_url' => $this->appPromoDownloadUrl,
                'app_promo_button_label' => $this->appPromoButtonLabel,
                'app_promo_coming_soon_label' => $this->appPromoComingSoonLabel,
            ], auth()->user());
            $this->flashMessage = 'Website, Header & Branding settings saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }


    public function saveFooterLegalSettings(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            $cms->saveWebsiteSettings([
                'footer_legal_visible' => $this->footerLegalVisible,
                'footer_legal_heading_visible' => $this->footerLegalHeadingVisible,
                'footer_legal_privacy_visible' => $this->footerLegalPrivacyVisible,
                'footer_legal_privacy_label' => $this->footerLegalPrivacyLabel,
                'footer_legal_privacy_slug' => $this->footerLegalPrivacySlug,
                'footer_legal_privacy_order' => $this->footerLegalPrivacyOrder,
                'footer_legal_terms_visible' => $this->footerLegalTermsVisible,
                'footer_legal_terms_label' => $this->footerLegalTermsLabel,
                'footer_legal_terms_slug' => $this->footerLegalTermsSlug,
                'footer_legal_terms_order' => $this->footerLegalTermsOrder,
                'footer_legal_refund_visible' => $this->footerLegalRefundVisible,
                'footer_legal_refund_label' => $this->footerLegalRefundLabel,
                'footer_legal_refund_slug' => $this->footerLegalRefundSlug,
                'footer_legal_refund_order' => $this->footerLegalRefundOrder,
            ], auth()->user());
            $this->flashMessage = 'Footer Legal & Policies settings saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }


    public function saveFooterSocialSettings(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            $cms->saveWebsiteSettings([
                'footer_social_visible' => $this->footerSocialVisible,
                'footer_social_heading' => $this->footerSocialHeading,
                'facebook_url' => $this->facebookUrl,
                'footer_facebook_visible' => $this->footerFacebookVisible,
                'footer_facebook_icon_visible' => $this->footerFacebookIconVisible,
                'footer_facebook_order' => $this->footerFacebookOrder,
                'instagram_url' => $this->instagramUrl,
                'footer_instagram_visible' => $this->footerInstagramVisible,
                'footer_instagram_icon_visible' => $this->footerInstagramIconVisible,
                'footer_instagram_order' => $this->footerInstagramOrder,
                'youtube_url' => $this->youtubeUrl,
                'footer_youtube_visible' => $this->footerYoutubeVisible,
                'footer_youtube_icon_visible' => $this->footerYoutubeIconVisible,
                'footer_youtube_order' => $this->footerYoutubeOrder,
                'linkedin_url' => $this->linkedinUrl,
                'footer_linkedin_visible' => $this->footerLinkedinVisible,
                'footer_linkedin_icon_visible' => $this->footerLinkedinIconVisible,
                'footer_linkedin_order' => $this->footerLinkedinOrder,
                'x_url' => $this->xUrl,
                'footer_x_visible' => $this->footerXVisible,
                'footer_x_icon_visible' => $this->footerXIconVisible,
                'footer_x_order' => $this->footerXOrder,
            ], auth()->user());
            $this->flashMessage = 'Footer Follow Us social settings saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }

    public function saveAppPromoSettings(WebsiteCmsService $cms): void
    {
        $this->authorizeCms(['website.manage']);
        $this->resetAlerts();
        try {
            if ($this->appPromoImageFile !== null) {
                $this->appPromoImagePath = $cms->uploadBrandLogo($this->appPromoImageFile, auth()->user(), 'app-promo');
                $this->appPromoImageFile = null;
            }
            $cms->saveWebsiteSettings([
                'app_promo_enabled' => $this->appPromoEnabled,
                'app_promo_heading' => $this->appPromoHeading,
                'app_promo_description' => $this->appPromoDescription,
                'app_promo_image_path' => $this->appPromoImagePath,
                'app_promo_download_url' => $this->appPromoDownloadUrl,
                'app_promo_button_label' => $this->appPromoButtonLabel,
                'app_promo_coming_soon_label' => $this->appPromoComingSoonLabel,
            ], auth()->user());
            $this->flashMessage = 'App Promotion settings saved.';
        } catch (ValidationException $e) {
            $this->errorMessage = collect($e->errors())->flatten()->first();
        }
    }



    protected function resetAlerts(): void
    {
        $this->flashMessage = null;
        $this->errorMessage = null;
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function authorizeCms(array $permissions): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }
        if ($user->hasRole('super_admin')) {
            return;
        }
        foreach ($permissions as $perm) {
            if ($user->can($perm)) {
                return;
            }
        }
        abort(403);
    }

    public function render(WebsiteCmsService $cms): View
    {
        return view('livewire.admin.website.index', [
            'stats' => $cms->getDashboardStats(),
            'sections' => CmsHomepageSection::query()->orderBy('display_order')->get(),
            'pages' => CmsPage::query()->latest('id')->paginate(15),
            'allCmsPages' => CmsPage::query()->orderBy('title')->get(['id', 'title', 'slug', 'status']),
            'navItems' => CmsNavigationItem::query()->orderBy('location')->orderBy('display_order')->get(),
            'banners' => PromotionalBanner::query()->orderBy('sort_order')->latest('id')->get(),
            'mediaAssets' => CmsMediaAsset::query()
                ->when(trim($this->mediaSearch) !== '', fn ($q) => $q->where('file_name', 'like', '%'.trim($this->mediaSearch).'%'))
                ->latest('id')
                ->paginate(12),
            'approvedReviews' => Review::query()
                ->where('status', 'approved')
                ->with(['customer:id,name', 'service:id,name'])
                ->orderByDesc('is_featured_testimonial')
                ->orderBy('testimonial_order')
                ->paginate(15),
            'inquiries' => $cms->paginateInquiries(['status' => $this->inquiryStatusFilter, 'search' => $this->inquirySearch], 15),
        ]);
    }
}
