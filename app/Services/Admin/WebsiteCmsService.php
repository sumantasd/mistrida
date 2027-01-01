<?php

namespace App\Services\Admin;

use App\Models\CmsHomepageSection;
use App\Models\CmsMediaAsset;
use App\Models\CmsNavigationItem;
use App\Models\CmsPage;
use App\Models\ContactInquiry;
use App\Models\PromotionalBanner;
use App\Models\Review;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WebsiteCmsService
{
    public const INQUIRY_STATUSES = ['new', 'in_progress', 'replied', 'resolved', 'spam'];

    public const NAV_LOCATIONS = ['header', 'footer_quick', 'footer_services', 'footer_support'];

    /**
     * Canonical Legal & Policies pages registry (ordered 1..11).
     *
     * @var array<string, array{title: string, order: int, meta: string}>
     */
    public const LEGAL_PAGES = [
        'privacy-policy' => [
            'title' => 'Privacy Policy',
            'order' => 1,
            'meta' => 'Learn how Mistrida Technologies collects, verifies, protects, and uses customer and partner data across bookings, authentication, and payments.',
        ],
        'terms-and-conditions' => [
            'title' => 'Terms & Conditions',
            'order' => 2,
            'meta' => 'Review Mistri Da Terms & Conditions for customer bookings, partner verification, service pricing, Pay on Service, and platform usage.',
        ],
        'cancellation-and-refund-policy' => [
            'title' => 'Cancellation & Refund Policy',
            'order' => 3,
            'meta' => 'Understand Mistri Da customer booking cancellations, Pay on Service, online payment refund eligibility, and partner wallet recharge rules.',
        ],
        'payment-policy' => [
            'title' => 'Payment Policy',
            'order' => 4,
            'meta' => 'Review Pay on Service, Admin-enabled online payment gateways, payment confirmation, failed transactions, and dispute handling on Mistri Da.',
        ],
        'service-delivery-policy' => [
            'title' => 'Service Delivery Policy',
            'order' => 5,
            'meta' => 'Learn how Mistri Da handles booking placement, partner assignment, service visits, completion verification, and rescheduling.',
        ],
        'mistri-partner-terms' => [
            'title' => 'Partner Terms & Conditions',
            'order' => 6,
            'meta' => 'Review Mistri Da Partner Terms covering registration, KYC verification, booking acceptance, wallet fees, and professional conduct.',
        ],
        'user-agreement' => [
            'title' => 'User Agreement',
            'order' => 7,
            'meta' => 'Understand customer account responsibilities, acceptable platform usage, booking obligations, and payment terms on Mistri Da.',
        ],
        'disclaimer' => [
            'title' => 'Disclaimer',
            'order' => 8,
            'meta' => 'Read the Mistri Da platform disclaimer explaining our marketplace role, service partner responsibilities, and liability limitations.',
        ],
        'cookie-policy' => [
            'title' => 'Cookie Policy',
            'order' => 9,
            'meta' => 'Learn how Mistri Da uses essential session cookies, preference storage, and browser technologies across web and WebView.',
        ],
        'grievance-redressal-policy' => [
            'title' => 'Grievance Redressal Policy',
            'order' => 10,
            'meta' => 'View Mistrida Technologies official grievance submission, tracking, and escalation workflow.',
        ],
        'contact-and-legal-information' => [
            'title' => 'Contact & Legal Information',
            'order' => 11,
            'meta' => 'Official company identity, registered address, and verified support contact details for Mistrida Technologies.',
        ],
        'safety-and-misconduct-policy' => [
            'title' => 'Safety, Misconduct, Harassment & Personal Responsibility Policy',
            'order' => 12,
            'meta' => 'Review Mistrida Technologies standards for expected behaviour, prohibited conduct, individual responsibility, misconduct reporting, and safety enforcement.',
        ],
    ];

    public function __construct(
        protected ActivityLogger $activityLogger,
        protected NotificationManagementService $notificationService,
    ) {}

    public function ensureInitialContent(): void
    {
        if (CmsHomepageSection::query()->count() === 0) {
            $defaults = [
                ['hero', 'Trusted Home Services at Your Doorstep', 'Book verified electricians, plumbers, carpenters, and technicians across your city.', 'Verified Local Mistris', 'Book a Service', '/services', 'Become a Mistri', '/become-a-mistri', 1],
                ['categories', 'Popular Service Categories', 'Choose from essential home repair and maintenance categories.', null, 'View All Services', '/services', null, null, 2],
                ['featured_services', 'Featured Services', 'Transparent base pricing with verified local professionals.', null, 'Explore Services', '/services', null, null, 3],
                ['how_it_works', 'How Mistri Da Works', 'Select a service, choose an eligible Mistri, and confirm your booking in minutes.', null, 'Learn More', '/how-it-works', null, null, 4],
                ['why_choose', 'Why Choose Mistri Da', 'Verified professionals, transparent pricing, and dedicated support.', null, null, null, null, null, 5],
                ['testimonials', 'What Our Customers Say', 'Verified ratings and reviews from completed bookings.', null, null, null, null, null, 6],
                ['offers', 'Active Offers & Deals', 'Save on your next home service booking with active promo codes.', null, null, null, null, null, 7],
                ['app_download', 'Mistri Da Mobile Experience', 'Manage bookings, track Mistri arrival, and view digital invoices.', null, 'Contact Us', '/contact', null, null, 8],
                ['contact_cta', 'Need Help With a Custom Job?', 'Reach out to our team for assistance with bookings or partnerships.', null, 'Send Inquiry', '/contact', null, null, 9],
            ];

            foreach ($defaults as [$key, $title, $subtitle, $badge, $ctaLabel, $ctaUrl, $secLabel, $secUrl, $order]) {
                $payload = [
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'badge_text' => $badge,
                    'cta_label' => $ctaLabel,
                    'cta_url' => $ctaUrl,
                    'secondary_cta_label' => $secLabel,
                    'secondary_cta_url' => $secUrl,
                ];
                CmsHomepageSection::query()->create([
                    'section_key' => $key,
                    'title' => $title,
                    'subtitle' => $subtitle,
                    'badge_text' => $badge,
                    'cta_label' => $ctaLabel,
                    'cta_url' => $ctaUrl,
                    'secondary_cta_label' => $secLabel,
                    'secondary_cta_url' => $secUrl,
                    'draft_payload' => $payload,
                    'published_payload' => $payload,
                    'status' => 'published',
                    'is_enabled' => true,
                    'display_order' => $order,
                    'published_at' => now(),
                ]);
            }
        }

        if (CmsPage::query()->count() === 0) {
            $pages = [
                ['About Mistrida', 'about-us', '<p>Mistri Da connects households with verified local home-service professionals. Edit this page from the Admin Panel.</p>', 'published'],
                ['Contact Us', 'contact-us', '<p>Have a question or service inquiry? Use our online contact form below to reach our team.</p>', 'published'],
                ['How It Works', 'how-it-works', '<p>1. Pick a service. 2. Choose an eligible verified Mistri. 3. Confirm your booking and pay securely.</p>', 'published'],
                ['Become a Mistri', 'become-a-mistri', '<p>Join Mistri Da as a verified service partner. Edit onboarding details in Admin CMS.</p>', 'published'],
                ['Privacy Policy', 'privacy-policy', self::defaultPrivacyPolicyContent(), 'draft'],
                ['Terms & Conditions', 'terms-and-conditions', self::defaultTermsAndConditionsContent(), 'draft'],
                ['Cancellation & Refund Policy', 'cancellation-and-refund-policy', self::defaultCancellationAndRefundContent(), 'draft'],
                ['FAQ', 'faq', '<p>Frequently asked questions about booking, pricing, and Mistri verification. Edit from Admin CMS.</p>', 'published'],
            ];

            foreach ($pages as [$title, $slug, $content, $status]) {
                CmsPage::query()->create([
                    'title' => $title,
                    'slug' => $slug,
                    'content' => $content,
                    'status' => $status,
                    'seo_title' => "{$title} | Mistri Da",
                    'meta_description' => match ($slug) {
                        'privacy-policy' => 'Learn how Mistri Da collects, verifies, protects, and uses customer and Mistri partner data across bookings, OTP authentication, and Pay on Service.',
                        'terms-and-conditions' => 'Review Mistri Da Terms & Conditions for customer-selected Mistri bookings, Mistri-specific pricing, Pay on Service, cancellations, and platform use.',
                        'cancellation-and-refund-policy' => 'Understand Mistri Da booking cancellation rules, Mistri rejection and expiry handling, Pay on Service, inspection fees, and refund workflows.',
                        default => null,
                    },
                    'published_at' => $status === 'published' ? now() : null,
                ]);
            }
        }

        if (CmsNavigationItem::query()->count() === 0) {
            $header = [
                ['Home', '/', false, false, 1],
                ['Services', '/services', false, false, 2],
                ['How It Works', '/how-it-works', false, false, 3],
                ['Offers', '/offers', false, false, 4],
                ['About Mistrida', '/about-us', false, false, 5],
                ['Contact Us', '/contact', false, false, 6],
            ];
            foreach ($header as [$label, $url, $ext, $cta, $order]) {
                CmsNavigationItem::query()->create([
                    'location' => 'header',
                    'label' => $label,
                    'url' => $url,
                    'is_external' => $ext,
                    'is_visible' => true,
                    'is_cta' => $cta,
                    'display_order' => $order,
                ]);
            }

            $footerQuick = [
                ['About Us', '/about-us', 1],
                ['How It Works', '/how-it-works', 2],
                ['Become a Mistri', '/become-a-mistri', 3],
                ['FAQ', '/faq', 4],
                ['Contact Us', '/contact', 5],
            ];
            foreach ($footerQuick as [$label, $url, $order]) {
                CmsNavigationItem::query()->create([
                    'location' => 'footer_quick',
                    'label' => $label,
                    'url' => $url,
                    'is_visible' => true,
                    'display_order' => $order,
                ]);
            }
        }

        $this->ensureLegalPages();
    }

    /**
     * Safely ensure all 11 Legal & Policies CMS pages exist without overwriting Admin edits.
     */
    public function ensureLegalPages(): void
    {
        $existingSlugs = CmsPage::withTrashed()
            ->whereIn('slug', array_keys(self::LEGAL_PAGES))
            ->pluck('slug')
            ->all();

        $defaults = [
            'privacy-policy' => [self::defaultPrivacyPolicyContent(), 'draft'],
            'terms-and-conditions' => [self::defaultTermsAndConditionsContent(), 'draft'],
            'cancellation-and-refund-policy' => [self::defaultCancellationAndRefundContent(), 'draft'],
            'payment-policy' => [self::defaultPaymentPolicyContent(), 'published'],
            'service-delivery-policy' => [self::defaultServiceDeliveryPolicyContent(), 'published'],
            'mistri-partner-terms' => [self::defaultPartnerTermsContent(), 'published'],
            'user-agreement' => [self::defaultUserAgreementContent(), 'published'],
            'disclaimer' => [self::defaultDisclaimerContent(), 'published'],
            'cookie-policy' => [self::defaultCookiePolicyContent(), 'published'],
            'grievance-redressal-policy' => [self::defaultGrievanceRedressalContent(), 'published'],
            'contact-and-legal-information' => [self::defaultContactAndLegalContent(), 'published'],
            'safety-and-misconduct-policy' => [self::defaultSafetyAndMisconductContent(), 'published'],
        ];

        foreach (self::LEGAL_PAGES as $slug => $meta) {
            if (in_array($slug, $existingSlugs, true)) {
                continue;
            }
            [$content, $status] = $defaults[$slug];
            CmsPage::query()->create([
                'title' => $meta['title'],
                'slug' => $slug,
                'content' => $content,
                'status' => $status,
                'seo_title' => "{$meta['title']} | Mistri Da",
                'meta_description' => $meta['meta'],
                'published_at' => $status === 'published' ? now() : null,
            ]);
        }
    }

    public function sanitizeHtml(?string $html): string
    {
        $raw = (string) ($html ?? '');
        if (trim($raw) === '') {
            return '';
        }

        // Remove dangerous tags and their inner content
        $clean = preg_replace('/<\s*(script|style|iframe|object|embed|form)[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $raw) ?? $raw;
        // Strip remaining dangerous self-closing tags
        $clean = preg_replace('/<\s*(script|iframe|object|embed)[^>]*\/?>/is', '', $clean) ?? $clean;
        // Strip inline event handlers (onload=, onclick=, onerror=, etc.)
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean) ?? $clean;
        // Neutralize javascript: / vbscript: / data: URIs
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*(?:javascript|vbscript|data):[^"\']*\2/i', '$1=$2#$2', $clean) ?? $clean;

        return trim($clean);
    }

    public function sanitizeUrl(?string $url): string
    {
        $trimmed = trim((string) ($url ?? ''));
        if ($trimmed === '') {
            return '#';
        }

        if (preg_match('/^\s*(?:javascript|vbscript|data):/i', $trimmed) === 1) {
            throw ValidationException::withMessages(['url' => 'Unsafe URL scheme is not permitted.']);
        }

        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            return $trimmed;
        }

        if (preg_match('/^(?:https?:\/\/|mailto:|tel:)/i', $trimmed) === 1) {
            return $trimmed;
        }

        throw ValidationException::withMessages(['url' => 'URL must start with /, #, http://, https://, mailto:, or tel:.']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function savePage(array $data, User $actor, ?CmsPage $page = null): CmsPage
    {
        $title = trim((string) $data['title']);
        $slug = Str::slug(trim((string) ($data['slug'] ?? $title)));
        if ($slug === '') {
            throw ValidationException::withMessages(['slug' => 'A valid page slug is required.']);
        }

        $reservedSlugs = [
            'admin', 'customer', 'mistri', 'partner', 'services', 'mistris', 'offers',
            'pages', 'contact', 'login', 'register', 'logout', 'api',
            'up', 'livewire', 'storage', 'build', 'sanctum',
        ];
        if (in_array($slug, $reservedSlugs, true)) {
            throw ValidationException::withMessages(['slug' => "The slug '{$slug}' is reserved by the application."]);
        }

        $duplicate = CmsPage::query()
            ->where('slug', $slug)
            ->when($page !== null, fn ($q) => $q->whereKeyNot($page->id))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages(['slug' => "A CMS page with slug '{$slug}' already exists."]);
        }

        $status = in_array(($data['status'] ?? 'draft'), ['draft', 'published'], true)
            ? (string) $data['status']
            : 'draft';

        $canonical = ! empty($data['canonical_url']) ? $this->sanitizeUrl((string) $data['canonical_url']) : null;

        $payload = [
            'title' => $title,
            'slug' => $slug,
            'content' => $this->sanitizeHtml((string) ($data['content'] ?? '')),
            'excerpt' => isset($data['excerpt']) ? strip_tags(trim((string) $data['excerpt'])) : null,
            'featured_image_path' => isset($data['featured_image_path']) ? trim((string) $data['featured_image_path']) ?: null : $page?->featured_image_path,
            'status' => $status,
            'seo_title' => isset($data['seo_title']) ? trim((string) $data['seo_title']) ?: null : null,
            'meta_description' => isset($data['meta_description']) ? trim((string) $data['meta_description']) ?: null : null,
            'meta_keywords' => isset($data['meta_keywords']) ? trim((string) $data['meta_keywords']) ?: null : null,
            'canonical_url' => $canonical,
            'og_title' => isset($data['og_title']) ? trim((string) $data['og_title']) ?: null : null,
            'og_description' => isset($data['og_description']) ? trim((string) $data['og_description']) ?: null : null,
            'og_image_path' => isset($data['og_image_path']) ? trim((string) $data['og_image_path']) ?: null : null,
            'published_at' => $status === 'published' ? ($page?->published_at ?? now()) : null,
            'updated_by' => $actor->id,
        ];

        if ($page === null) {
            $payload['author_id'] = $actor->id;
            $created = CmsPage::query()->create($payload);
            $this->activityLogger->log('cms_page.created', "Created CMS page '{$created->title}'", $actor, $created);

            return $created;
        }

        $page->update($payload);
        $this->activityLogger->log('cms_page.updated', "Updated CMS page '{$page->title}'", $actor, $page);

        return $page->fresh();
    }

    public function publishPage(CmsPage $page, User $actor): CmsPage
    {
        $page->update([
            'status' => 'published',
            'published_at' => $page->published_at ?? now(),
            'updated_by' => $actor->id,
        ]);
        $this->activityLogger->log('cms_page.published', "Published CMS page '{$page->title}'", $actor, $page);

        return $page->fresh();
    }

    public function unpublishPage(CmsPage $page, User $actor): CmsPage
    {
        $page->update([
            'status' => 'draft',
            'updated_by' => $actor->id,
        ]);
        $this->activityLogger->log('cms_page.unpublished', "Unpublished CMS page '{$page->title}'", $actor, $page);

        return $page->fresh();
    }

    public function deletePage(CmsPage $page, User $actor): void
    {
        $title = $page->title;
        $page->delete();
        $this->activityLogger->log('cms_page.deleted', "Deleted CMS page '{$title}'", $actor, oldValues: ['title' => $title]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveHomepageSection(CmsHomepageSection $section, array $data, User $actor, bool $publishNow = false): CmsHomepageSection
    {
        $ctaUrl = ! empty($data['cta_url']) ? $this->sanitizeUrl((string) $data['cta_url']) : null;
        $secUrl = ! empty($data['secondary_cta_url']) ? $this->sanitizeUrl((string) $data['secondary_cta_url']) : null;

        $draftPayload = [
            'title' => trim((string) ($data['title'] ?? $section->title)),
            'subtitle' => isset($data['subtitle']) ? trim((string) $data['subtitle']) : null,
            'badge_text' => isset($data['badge_text']) ? trim((string) $data['badge_text']) : null,
            'cta_label' => isset($data['cta_label']) ? trim((string) $data['cta_label']) : null,
            'cta_url' => $ctaUrl,
            'secondary_cta_label' => isset($data['secondary_cta_label']) ? trim((string) $data['secondary_cta_label']) : null,
            'secondary_cta_url' => $secUrl,
            'image_path' => isset($data['image_path']) ? trim((string) $data['image_path']) ?: null : $section->image_path,
        ];

        $updates = [
            'title' => $draftPayload['title'],
            'subtitle' => $draftPayload['subtitle'],
            'badge_text' => $draftPayload['badge_text'],
            'cta_label' => $draftPayload['cta_label'],
            'cta_url' => $draftPayload['cta_url'],
            'secondary_cta_label' => $draftPayload['secondary_cta_label'],
            'secondary_cta_url' => $draftPayload['secondary_cta_url'],
            'image_path' => $draftPayload['image_path'],
            'draft_payload' => $draftPayload,
            'is_enabled' => (bool) ($data['is_enabled'] ?? $section->is_enabled),
            'display_order' => max(0, (int) ($data['display_order'] ?? $section->display_order)),
            'updated_by' => $actor->id,
            'status' => $publishNow ? 'published' : 'draft',
        ];

        if ($publishNow) {
            $updates['published_payload'] = $draftPayload;
            $updates['published_at'] = now();
        }

        $section->update($updates);
        $this->activityLogger->log('cms_homepage.updated', "Updated homepage section '{$section->section_key}'", $actor, $section);

        return $section->fresh();
    }

    public function publishHomepageSection(CmsHomepageSection $section, User $actor): CmsHomepageSection
    {
        $payload = $section->draft_payload ?? [
            'title' => $section->title,
            'subtitle' => $section->subtitle,
            'badge_text' => $section->badge_text,
            'cta_label' => $section->cta_label,
            'cta_url' => $section->cta_url,
            'secondary_cta_label' => $section->secondary_cta_label,
            'secondary_cta_url' => $section->secondary_cta_url,
            'image_path' => $section->image_path,
        ];

        $section->update([
            'published_payload' => $payload,
            'status' => 'published',
            'published_at' => now(),
            'updated_by' => $actor->id,
        ]);

        $this->activityLogger->log('cms_homepage.published', "Published homepage section '{$section->section_key}'", $actor, $section);

        return $section->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveNavigationItem(array $data, User $actor, ?CmsNavigationItem $item = null): CmsNavigationItem
    {
        $location = in_array(($data['location'] ?? 'header'), self::NAV_LOCATIONS, true)
            ? (string) $data['location']
            : 'header';

        $url = $this->sanitizeUrl((string) $data['url']);
        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;

        if ($item !== null && $parentId === $item->id) {
            throw ValidationException::withMessages(['parent_id' => 'A navigation item cannot be its own parent.']);
        }

        $payload = [
            'location' => $location,
            'parent_id' => $parentId,
            'label' => trim((string) $data['label']),
            'url' => $url,
            'is_external' => (bool) ($data['is_external'] ?? false),
            'is_visible' => (bool) ($data['is_visible'] ?? true),
            'is_cta' => (bool) ($data['is_cta'] ?? false),
            'display_order' => max(0, (int) ($data['display_order'] ?? 0)),
        ];

        if ($item === null) {
            $created = CmsNavigationItem::query()->create($payload);
            $this->activityLogger->log('cms_nav.created', "Created {$location} link '{$created->label}'", $actor, $created);

            return $created;
        }

        $item->update($payload);
        $this->activityLogger->log('cms_nav.updated', "Updated {$location} link '{$item->label}'", $actor, $item);

        return $item->fresh();
    }

    public function deleteNavigationItem(CmsNavigationItem $item, User $actor): void
    {
        $label = $item->label;
        CmsNavigationItem::query()->where('parent_id', $item->id)->update(['parent_id' => null]);
        $item->delete();
        $this->activityLogger->log('cms_nav.deleted', "Deleted navigation link '{$label}'", $actor);
    }

    /**
     * Upload a safe public image asset to the Media Library.
     *
     * @param  array<string, mixed>  $meta
     */
    public function uploadMedia(UploadedFile $file, array $meta, User $actor): CmsMediaAsset
    {
        $media = app(\App\Services\Media\MediaStorageService::class);
        $folder = Str::slug(trim((string) ($meta['folder'] ?? 'general'))) ?: 'general';
        $profile = match ($folder) {
            'homepage', 'hero' => 'homepage',
            'banners', 'banner' => 'banner',
            default => 'homepage',
        };
        $stored = $media->storeOptimizedImage($file, $profile);

        $asset = CmsMediaAsset::query()->create([
            'file_name' => $file->getClientOriginalName(),
            'disk' => $stored['disk'],
            'file_path' => $stored['path'],
            'mime_type' => $stored['mime'],
            'file_size' => $stored['size'],
            'alt_text' => isset($meta['alt_text']) ? trim((string) $meta['alt_text']) ?: null : null,
            'caption' => isset($meta['caption']) ? trim((string) $meta['caption']) ?: null : null,
            'folder' => $folder,
            'uploaded_by' => $actor->id,
        ]);

        $this->activityLogger->log('cms_media.uploaded', "Uploaded media '{$asset->file_name}'", $actor, $asset);

        return $asset;
    }

    public function deleteMedia(CmsMediaAsset $asset, User $actor): void
    {
        $path = $asset->file_path;

        $inPages = CmsPage::query()->where('featured_image_path', $path)->orWhere('og_image_path', $path)->exists();
        $inSections = CmsHomepageSection::query()->where('image_path', $path)->exists();
        $inBanners = PromotionalBanner::query()->where('image_path', $path)->orWhere('mobile_image_path', $path)->exists();
        $inSettings = SystemSetting::query()->whereIn('group', ['website', 'seo'])->where('value', $path)->exists();

        if ($inPages || $inSections || $inBanners || $inSettings) {
            throw ValidationException::withMessages([
                'media' => 'Cannot delete this media asset because it is currently referenced by a page, section, banner, or website setting.',
            ]);
        }

        $name = $asset->file_name;
        $disk = $asset->disk;
        $asset->delete();
        app(\App\Services\Media\MediaStorageService::class)->deleteIfUnreferenced($path, $disk ?: null);
        $this->activityLogger->log('cms_media.deleted', "Deleted media asset '{$name}'", $actor);
    }

    public function updateTestimonialDisplay(Review $review, bool $featured, int $order, User $actor): Review
    {
        if ($featured && $review->status !== 'approved') {
            throw ValidationException::withMessages([
                'review' => 'Only approved customer reviews can be featured as public testimonials.',
            ]);
        }

        $review->update([
            'is_featured_testimonial' => $featured,
            'testimonial_order' => max(0, $order),
        ]);

        $this->activityLogger->log('cms_testimonial.updated', "Updated testimonial display for review #{$review->id}", $actor, $review);

        return $review->fresh();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitInquiry(array $data, ?string $ipAddress = null): ContactInquiry
    {
        $inquiry = DB::transaction(function () use ($data, $ipAddress): ContactInquiry {
            do {
                $number = 'INQ-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
            } while (ContactInquiry::query()->where('inquiry_number', $number)->exists());

            return ContactInquiry::query()->create([
                'inquiry_number' => $number,
                'name' => strip_tags(trim((string) $data['name'])),
                'email' => trim((string) $data['email']),
                'phone' => ! empty($data['phone']) ? strip_tags(trim((string) $data['phone'])) : null,
                'subject' => strip_tags(trim((string) $data['subject'])),
                'message' => strip_tags(trim((string) $data['message'])),
                'status' => 'new',
                'ip_address' => $ipAddress,
            ]);
        });

        $admins = User::query()
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin']))
            ->pluck('id')
            ->all();
        if ($admins !== []) {
            $now = now();
            $rows = array_map(fn (int $adminId): array => [
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\WebsiteInquiryNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $adminId,
                'data' => json_encode([
                    'title' => "New Website Inquiry {$inquiry->inquiry_number}",
                    'message' => "{$inquiry->name} submitted: {$inquiry->subject}",
                    'inquiry_number' => $inquiry->inquiry_number,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ], $admins);

            DB::table('notifications')->insert($rows);
        }

        $this->activityLogger->log('cms_inquiry.submitted', "New contact inquiry {$inquiry->inquiry_number}", null, $inquiry);

        return $inquiry;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateInquiry(ContactInquiry $inquiry, array $data, User $actor): ContactInquiry
    {
        $status = (string) ($data['status'] ?? $inquiry->status);
        if (! in_array($status, self::INQUIRY_STATUSES, true)) {
            throw ValidationException::withMessages(['status' => 'Invalid inquiry status.']);
        }

        $inquiry->update([
            'status' => $status,
            'admin_notes' => isset($data['admin_notes']) ? trim((string) $data['admin_notes']) : $inquiry->admin_notes,
            'assigned_to' => ! empty($data['assigned_to']) ? (int) $data['assigned_to'] : $inquiry->assigned_to,
            'replied_at' => $status === 'replied' ? ($inquiry->replied_at ?? now()) : $inquiry->replied_at,
            'resolved_at' => $status === 'resolved' ? ($inquiry->resolved_at ?? now()) : $inquiry->resolved_at,
        ]);

        $this->activityLogger->log('cms_inquiry.updated', "Updated inquiry {$inquiry->inquiry_number} ({$status})", $actor, $inquiry);

        return $inquiry->fresh('assignee:id,name');
    }

    public function uploadBrandLogo(UploadedFile $file, User $actor, string $variant = 'primary'): string
    {
        $mime = (string) $file->getMimeType();
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml'], true)) {
            throw ValidationException::withMessages(['logo' => 'Logo must be a PNG, JPG, WEBP, or SVG image.']);
        }

        if (($file->getSize() ?? 0) > 2 * 1024 * 1024) {
            throw ValidationException::withMessages(['logo' => 'Maximum logo size is 2 MB.']);
        }

        $media = app(\App\Services\Media\MediaStorageService::class);
        if ($mime === 'image/svg+xml') {
            $path = $file->store('cms/branding', $media->publicDisk());
        } else {
            $path = $media->storeOptimizedImage($file, 'branding')['path'];
        }

        $this->activityLogger->log('cms_branding.logo_uploaded', "Uploaded {$variant} header logo", $actor);

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    public function getWebsiteSettings(): array
    {
        $rows = SystemSetting::query()->where('group', 'website')->pluck('value', 'key');

        $bool = static fn (string $key, bool $default = true): bool => array_key_exists($key, $rows->all())
            ? filter_var($rows[$key], FILTER_VALIDATE_BOOLEAN)
            : $default;

        $logoHeight = (int) ($rows['website.logo_height_px'] ?? 44);
        $logoHeight = max(28, min(64, $logoHeight));

        $searchLimit = (int) ($rows['website.search_limit'] ?? 8);
        $searchLimit = max(3, min(12, $searchLimit));

        $business = app(\App\Services\BusinessContactService::class)->get();

        return [
            'site_name' => (string) ($rows['website.site_name'] ?? 'Mistri Da'),
            'tagline' => (string) ($rows['website.tagline'] ?? 'Trusted Home Services'),
            'logo_path' => (string) ($rows['website.logo_path'] ?? ''),
            'mobile_logo_path' => (string) ($rows['website.mobile_logo_path'] ?? ''),
            'logo_height_px' => $logoHeight,
            'logo_destination_url' => (string) ($rows['website.logo_destination_url'] ?? '/'),
            'favicon_path' => (string) ($rows['website.favicon_path'] ?? ''),
            'footer_description' => (string) ($rows['website.footer_description'] ?? 'Book verified and skilled Mistris for all your home and local service needs. Fast, Reliable and Hassle-Free.'),
            'footer_enabled' => $bool('website.footer_enabled', true),
            'footer_logo_path' => (string) ($rows['website.footer_logo_path'] ?? ''),
            'footer_services_visible' => $bool('website.footer_services_visible', true),
            'footer_services_limit' => max(2, min(10, (int) ($rows['website.footer_services_limit'] ?? 4))),
            'footer_inquiry_visible' => $bool('website.footer_inquiry_visible', true),
            'footer_inquiry_heading' => (string) ($rows['website.footer_inquiry_heading'] ?? 'Need Assistance?'),
            'footer_inquiry_description' => (string) ($rows['website.footer_inquiry_description'] ?? 'Have a custom repair request or partnership inquiry? Reach our support team directly.'),
            'footer_inquiry_cta_label' => (string) ($rows['website.footer_inquiry_cta_label'] ?? 'Send an Inquiry'),
            'footer_inquiry_cta_url' => (string) ($rows['website.footer_inquiry_cta_url'] ?? '/contact'),
            'footer_legal_visible' => $bool('website.footer_legal_visible', true),
            'footer_legal_heading_visible' => $bool('website.footer_legal_heading_visible', true),
            'footer_legal_privacy_visible' => $bool('website.footer_legal_privacy_visible', true),
            'footer_legal_privacy_label' => (string) ($rows['website.footer_legal_privacy_label'] ?? 'Privacy Policy'),
            'footer_legal_privacy_slug' => (string) ($rows['website.footer_legal_privacy_slug'] ?? 'privacy-policy'),
            'footer_legal_privacy_order' => max(1, min(10, (int) ($rows['website.footer_legal_privacy_order'] ?? 1))),
            'footer_legal_terms_visible' => $bool('website.footer_legal_terms_visible', true),
            'footer_legal_terms_label' => (string) ($rows['website.footer_legal_terms_label'] ?? 'Terms & Conditions'),
            'footer_legal_terms_slug' => (string) ($rows['website.footer_legal_terms_slug'] ?? 'terms-and-conditions'),
            'footer_legal_terms_order' => max(1, min(10, (int) ($rows['website.footer_legal_terms_order'] ?? 2))),
            'footer_legal_refund_visible' => $bool('website.footer_legal_refund_visible', true),
            'footer_legal_refund_label' => (string) ($rows['website.footer_legal_refund_label'] ?? 'Cancellation & Refund Policy'),
            'footer_legal_refund_slug' => (string) ($rows['website.footer_legal_refund_slug'] ?? 'cancellation-and-refund-policy'),
            'footer_legal_refund_order' => max(1, min(10, (int) ($rows['website.footer_legal_refund_order'] ?? 3))),
            'footer_social_visible' => $bool('website.footer_social_visible', true),
            'footer_social_heading' => (string) ($rows['website.footer_social_heading'] ?? 'Follow Us'),
            'footer_facebook_visible' => $bool('website.footer_facebook_visible', true),
            'footer_facebook_icon_visible' => $bool('website.footer_facebook_icon_visible', true),
            'footer_facebook_order' => max(1, min(10, (int) ($rows['website.footer_facebook_order'] ?? 1))),
            'footer_instagram_visible' => $bool('website.footer_instagram_visible', true),
            'footer_instagram_icon_visible' => $bool('website.footer_instagram_icon_visible', true),
            'footer_instagram_order' => max(1, min(10, (int) ($rows['website.footer_instagram_order'] ?? 2))),
            'footer_youtube_visible' => $bool('website.footer_youtube_visible', true),
            'footer_youtube_icon_visible' => $bool('website.footer_youtube_icon_visible', true),
            'footer_youtube_order' => max(1, min(10, (int) ($rows['website.footer_youtube_order'] ?? 3))),
            'footer_linkedin_visible' => $bool('website.footer_linkedin_visible', true),
            'footer_linkedin_icon_visible' => $bool('website.footer_linkedin_icon_visible', true),
            'footer_linkedin_order' => max(1, min(10, (int) ($rows['website.footer_linkedin_order'] ?? 4))),
            'footer_x_visible' => $bool('website.footer_x_visible', true),
            'footer_x_icon_visible' => $bool('website.footer_x_icon_visible', true),
            'footer_x_order' => max(1, min(10, (int) ($rows['website.footer_x_order'] ?? 5))),
            'footer_waves_visible' => $bool('website.footer_waves_visible', true),
            'footer_trust_visible' => $bool('website.footer_trust_visible', true),
            'footer_trust_1' => (string) ($rows['website.footer_trust_1'] ?? 'Secure Booking Experience'),
            'footer_trust_2' => (string) ($rows['website.footer_trust_2'] ?? 'Admin-Approved Partners'),
            'footer_trust_3' => (string) ($rows['website.footer_trust_3'] ?? 'Booking Status Updates'),
            'company_name' => $business['business_name'],
            'contact_email' => $business['email'],
            'contact_phone' => $business['phone_international'],
            'contact_address' => $business['full_address'],
            'contact_pin_code' => $business['pin_code'],
            'website_url' => $business['website_url'],
            'grievance_officer_name' => (string) (($rows['website.grievance_officer_name'] ?? '') !== '' ? $rows['website.grievance_officer_name'] : 'Grievance Officer'),
            'grievance_officer_designation' => (string) ($rows['website.grievance_officer_designation'] ?? ''),
            'facebook_url' => (string) ($rows['website.facebook_url'] ?? ''),
            'facebook_visible' => $bool('website.facebook_visible', true),
            'instagram_url' => (string) ($rows['website.instagram_url'] ?? ''),
            'instagram_visible' => $bool('website.instagram_visible', true),
            'youtube_url' => (string) ($rows['website.youtube_url'] ?? ''),
            'youtube_visible' => $bool('website.youtube_visible', true),
            'linkedin_url' => (string) ($rows['website.linkedin_url'] ?? ''),
            'linkedin_visible' => $bool('website.linkedin_visible', true),
            'x_url' => (string) ($rows['website.x_url'] ?? ''),
            'x_visible' => $bool('website.x_visible', true),
            'whatsapp_url' => (string) ($rows['website.whatsapp_url'] ?? ''),
            'whatsapp_visible' => $bool('website.whatsapp_visible', true),
            'copyright_text' => (string) ($rows['website.copyright_text'] ?? '© 2027 Mistrida Technologies | All rights reserved.'),
            'timezone' => (string) ($rows['website.timezone'] ?? 'Asia/Kolkata'),
            'locale' => (string) ($rows['website.locale'] ?? 'en'),
            'maintenance_mode' => filter_var($rows['website.maintenance_mode'] ?? '0', FILTER_VALIDATE_BOOLEAN),
            // Desktop Header settings
            'header_enabled' => $bool('website.header_enabled', true),
            'header_sticky' => $bool('website.header_sticky', true),
            'header_topbar_visible' => $bool('website.header_topbar_visible', true),
            'header_main_nav_visible' => $bool('website.header_main_nav_visible', true),
            'header_services_mega_menu' => $bool('website.header_services_mega_menu', true),
            // Location settings
            'location_selector_visible' => $bool('website.location_selector_visible', true),
            'location_gps_enabled' => $bool('website.location_gps_enabled', true),
            'location_manual_enabled' => $bool('website.location_manual_enabled', true),
            'location_default_city' => (string) ($rows['website.location_default_city'] ?? ''),
            // Topbar links
            'topbar_track_booking_visible' => $bool('website.topbar_track_booking_visible', true),
            'topbar_track_booking_label' => (string) ($rows['website.topbar_track_booking_label'] ?? 'Track Booking'),
            'topbar_track_booking_url' => (string) ($rows['website.topbar_track_booking_url'] ?? '/customer/dashboard'),
            'topbar_help_visible' => $bool('website.topbar_help_visible', true),
            'topbar_help_label' => (string) ($rows['website.topbar_help_label'] ?? 'Help & Support'),
            'topbar_help_url' => (string) ($rows['website.topbar_help_url'] ?? '/contact'),
            'topbar_partner_visible' => $bool('website.topbar_partner_visible', true),
            'topbar_partner_label' => (string) ($rows['website.topbar_partner_label'] ?? 'Become a Mistri'),
            'topbar_partner_url' => (string) ($rows['website.topbar_partner_url'] ?? '/partner'),
            // Search settings
            'search_enabled' => $bool('website.search_enabled', true),
            'search_placeholder' => (string) ($rows['website.search_placeholder'] ?? 'Search categories, subcategories, or services...'),
            'search_limit' => $searchLimit,
            // Customer action buttons
            'login_visible' => $bool('website.login_visible', true),
            'login_label' => (string) ($rows['website.login_label'] ?? 'Login'),
            'register_visible' => $bool('website.register_visible', true),
            'register_label' => (string) ($rows['website.register_label'] ?? 'Register'),
            // App Promotion section
            'app_promo_enabled' => $bool('website.app_promo_enabled', true),
            'app_promo_heading' => (string) ($rows['website.app_promo_heading'] ?? 'Get the Mistri Da App'),
            'app_promo_description' => (string) ($rows['website.app_promo_description'] ?? 'Book services, track your bookings, and explore verified local professionals from anywhere.'),
            'app_promo_image_path' => (string) ($rows['website.app_promo_image_path'] ?? 'images/website/app-mockup.jpg'),
            'app_promo_download_url' => (string) ($rows['website.app_promo_download_url'] ?? ''),
            'app_promo_button_label' => (string) ($rows['website.app_promo_button_label'] ?? 'Download the App'),
            'app_promo_coming_soon_label' => (string) ($rows['website.app_promo_coming_soon_label'] ?? 'Coming Soon'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveWebsiteSettings(array $data, User $actor): void
    {
        $existing = $this->getWebsiteSettings();

        foreach (['facebook_url', 'instagram_url', 'youtube_url', 'linkedin_url', 'x_url', 'whatsapp_url', 'app_promo_download_url'] as $socialField) {
            $rawSocial = trim((string) ($data[$socialField] ?? ''));
            if ($rawSocial !== '') {
                $this->sanitizeUrl($rawSocial);
                if (preg_match('/^https?:\/\//i', $rawSocial) !== 1 || filter_var($rawSocial, FILTER_VALIDATE_URL) === false) {
                    throw ValidationException::withMessages([
                        $socialField => 'External URLs must be valid http:// or https:// URLs.',
                    ]);
                }
            }
        }

        foreach (['logo_destination_url', 'topbar_track_booking_url', 'topbar_help_url', 'topbar_partner_url', 'footer_inquiry_cta_url'] as $urlField) {
            if (! empty($data[$urlField])) {
                $this->sanitizeUrl((string) $data[$urlField]);
            }
        }

        $logoHeight = max(28, min(64, (int) ($data['logo_height_px'] ?? $existing['logo_height_px'])));
        $searchLimit = max(3, min(12, (int) ($data['search_limit'] ?? $existing['search_limit'])));

        $boolVal = static fn (string $field) => array_key_exists($field, $data)
            ? (! empty($data[$field]) ? '1' : '0')
            : ($existing[$field] ? '1' : '0');

        $pairs = [
            'website.site_name' => trim((string) ($data['site_name'] ?? $existing['site_name'])),
            'website.tagline' => trim((string) ($data['tagline'] ?? $existing['tagline'])),
            'website.logo_path' => trim((string) ($data['logo_path'] ?? $existing['logo_path'])),
            'website.mobile_logo_path' => trim((string) ($data['mobile_logo_path'] ?? $existing['mobile_logo_path'])),
            'website.logo_height_px' => (string) $logoHeight,
            'website.logo_destination_url' => trim((string) ($data['logo_destination_url'] ?? $existing['logo_destination_url'])) ?: '/',
            'website.favicon_path' => trim((string) ($data['favicon_path'] ?? $existing['favicon_path'])),
            'website.footer_description' => trim((string) ($data['footer_description'] ?? $existing['footer_description'])),
            'website.footer_enabled' => $boolVal('footer_enabled'),
            'website.footer_logo_path' => trim((string) ($data['footer_logo_path'] ?? $existing['footer_logo_path'])),
            'website.footer_services_visible' => $boolVal('footer_services_visible'),
            'website.footer_services_limit' => (string) max(2, min(10, (int) ($data['footer_services_limit'] ?? $existing['footer_services_limit']))),
            'website.footer_inquiry_visible' => $boolVal('footer_inquiry_visible'),
            'website.footer_inquiry_heading' => trim((string) ($data['footer_inquiry_heading'] ?? $existing['footer_inquiry_heading'])) ?: 'Need Assistance?',
            'website.footer_inquiry_description' => trim((string) ($data['footer_inquiry_description'] ?? $existing['footer_inquiry_description'])),
            'website.footer_inquiry_cta_label' => trim((string) ($data['footer_inquiry_cta_label'] ?? $existing['footer_inquiry_cta_label'])) ?: 'Send an Inquiry',
            'website.footer_inquiry_cta_url' => trim((string) ($data['footer_inquiry_cta_url'] ?? $existing['footer_inquiry_cta_url'])) ?: '/contact',
            'website.footer_legal_visible' => $boolVal('footer_legal_visible'),
            'website.footer_legal_heading_visible' => $boolVal('footer_legal_heading_visible'),
            'website.footer_legal_privacy_visible' => $boolVal('footer_legal_privacy_visible'),
            'website.footer_legal_privacy_label' => trim((string) ($data['footer_legal_privacy_label'] ?? $existing['footer_legal_privacy_label'])) ?: 'Privacy Policy',
            'website.footer_legal_privacy_slug' => trim((string) ($data['footer_legal_privacy_slug'] ?? $existing['footer_legal_privacy_slug'])) ?: 'privacy-policy',
            'website.footer_legal_privacy_order' => (string) max(1, min(10, (int) ($data['footer_legal_privacy_order'] ?? $existing['footer_legal_privacy_order']))),
            'website.footer_legal_terms_visible' => $boolVal('footer_legal_terms_visible'),
            'website.footer_legal_terms_label' => trim((string) ($data['footer_legal_terms_label'] ?? $existing['footer_legal_terms_label'])) ?: 'Terms & Conditions',
            'website.footer_legal_terms_slug' => trim((string) ($data['footer_legal_terms_slug'] ?? $existing['footer_legal_terms_slug'])) ?: 'terms-and-conditions',
            'website.footer_legal_terms_order' => (string) max(1, min(10, (int) ($data['footer_legal_terms_order'] ?? $existing['footer_legal_terms_order']))),
            'website.footer_legal_refund_visible' => $boolVal('footer_legal_refund_visible'),
            'website.footer_legal_refund_label' => trim((string) ($data['footer_legal_refund_label'] ?? $existing['footer_legal_refund_label'])) ?: 'Cancellation & Refund Policy',
            'website.footer_legal_refund_slug' => trim((string) ($data['footer_legal_refund_slug'] ?? $existing['footer_legal_refund_slug'])) ?: 'cancellation-and-refund-policy',
            'website.footer_legal_refund_order' => (string) max(1, min(10, (int) ($data['footer_legal_refund_order'] ?? $existing['footer_legal_refund_order']))),
            'website.footer_social_visible' => $boolVal('footer_social_visible'),
            'website.footer_social_heading' => trim((string) ($data['footer_social_heading'] ?? $existing['footer_social_heading'])) ?: 'Follow Us',
            'website.footer_facebook_visible' => $boolVal('footer_facebook_visible'),
            'website.footer_facebook_icon_visible' => $boolVal('footer_facebook_icon_visible'),
            'website.footer_facebook_order' => (string) max(1, min(10, (int) ($data['footer_facebook_order'] ?? $existing['footer_facebook_order']))),
            'website.footer_instagram_visible' => $boolVal('footer_instagram_visible'),
            'website.footer_instagram_icon_visible' => $boolVal('footer_instagram_icon_visible'),
            'website.footer_instagram_order' => (string) max(1, min(10, (int) ($data['footer_instagram_order'] ?? $existing['footer_instagram_order']))),
            'website.footer_youtube_visible' => $boolVal('footer_youtube_visible'),
            'website.footer_youtube_icon_visible' => $boolVal('footer_youtube_icon_visible'),
            'website.footer_youtube_order' => (string) max(1, min(10, (int) ($data['footer_youtube_order'] ?? $existing['footer_youtube_order']))),
            'website.footer_linkedin_visible' => $boolVal('footer_linkedin_visible'),
            'website.footer_linkedin_icon_visible' => $boolVal('footer_linkedin_icon_visible'),
            'website.footer_linkedin_order' => (string) max(1, min(10, (int) ($data['footer_linkedin_order'] ?? $existing['footer_linkedin_order']))),
            'website.footer_x_visible' => $boolVal('footer_x_visible'),
            'website.footer_x_icon_visible' => $boolVal('footer_x_icon_visible'),
            'website.footer_x_order' => (string) max(1, min(10, (int) ($data['footer_x_order'] ?? $existing['footer_x_order']))),
            'website.footer_waves_visible' => $boolVal('footer_waves_visible'),
            'website.footer_trust_visible' => $boolVal('footer_trust_visible'),
            'website.footer_trust_1' => trim((string) ($data['footer_trust_1'] ?? $existing['footer_trust_1'])) ?: 'Secure Booking Experience',
            'website.footer_trust_2' => trim((string) ($data['footer_trust_2'] ?? $existing['footer_trust_2'])) ?: 'Admin-Approved Partners',
            'website.footer_trust_3' => trim((string) ($data['footer_trust_3'] ?? $existing['footer_trust_3'])) ?: 'Booking Status Updates',
            'website.company_name' => trim((string) ($data['company_name'] ?? $existing['company_name'])) ?: 'Mistrida Technologies',
            'website.contact_email' => trim((string) ($data['contact_email'] ?? $existing['contact_email'])) ?: 'support@mistrida.com',
            'website.contact_phone' => trim((string) ($data['contact_phone'] ?? $existing['contact_phone'])) ?: '+91 7029737769',
            'website.contact_address' => trim((string) ($data['contact_address'] ?? $existing['contact_address'])) ?: '2 No. Rathdanga Muchipara Lane, Rathtala Busstand, Ranaghat, Nadia, West Bengal, India – PIN 741201',
            'website.contact_pin_code' => trim((string) ($data['contact_pin_code'] ?? $existing['contact_pin_code'])),
            'website.website_url' => trim((string) ($data['website_url'] ?? $existing['website_url'])) ?: 'https://mistrida.com',
            'website.grievance_officer_name' => trim((string) ($data['grievance_officer_name'] ?? $existing['grievance_officer_name'])),
            'website.grievance_officer_designation' => trim((string) ($data['grievance_officer_designation'] ?? $existing['grievance_officer_designation'])),
            'website.facebook_url' => trim((string) ($data['facebook_url'] ?? $existing['facebook_url'])),
            'website.facebook_visible' => $boolVal('facebook_visible'),
            'website.instagram_url' => trim((string) ($data['instagram_url'] ?? $existing['instagram_url'])),
            'website.instagram_visible' => $boolVal('instagram_visible'),
            'website.youtube_url' => trim((string) ($data['youtube_url'] ?? $existing['youtube_url'])),
            'website.youtube_visible' => $boolVal('youtube_visible'),
            'website.linkedin_url' => trim((string) ($data['linkedin_url'] ?? $existing['linkedin_url'])),
            'website.linkedin_visible' => $boolVal('linkedin_visible'),
            'website.x_url' => trim((string) ($data['x_url'] ?? $existing['x_url'])),
            'website.x_visible' => $boolVal('x_visible'),
            'website.whatsapp_url' => trim((string) ($data['whatsapp_url'] ?? $existing['whatsapp_url'])),
            'website.whatsapp_visible' => $boolVal('whatsapp_visible'),
            'website.copyright_text' => trim((string) ($data['copyright_text'] ?? $existing['copyright_text'])),
            'website.timezone' => trim((string) ($data['timezone'] ?? $existing['timezone'])),
            'website.locale' => trim((string) ($data['locale'] ?? $existing['locale'])),
            'website.maintenance_mode' => ! empty($data['maintenance_mode']) ? '1' : '0',
            'website.header_enabled' => $boolVal('header_enabled'),
            'website.header_sticky' => $boolVal('header_sticky'),
            'website.header_topbar_visible' => $boolVal('header_topbar_visible'),
            'website.header_main_nav_visible' => $boolVal('header_main_nav_visible'),
            'website.header_services_mega_menu' => $boolVal('header_services_mega_menu'),
            'website.location_selector_visible' => $boolVal('location_selector_visible'),
            'website.location_gps_enabled' => $boolVal('location_gps_enabled'),
            'website.location_manual_enabled' => $boolVal('location_manual_enabled'),
            'website.location_default_city' => trim((string) ($data['location_default_city'] ?? $existing['location_default_city'])),
            'website.topbar_track_booking_visible' => $boolVal('topbar_track_booking_visible'),
            'website.topbar_track_booking_label' => trim((string) ($data['topbar_track_booking_label'] ?? $existing['topbar_track_booking_label'])) ?: 'Track Booking',
            'website.topbar_track_booking_url' => trim((string) ($data['topbar_track_booking_url'] ?? $existing['topbar_track_booking_url'])) ?: '/customer/dashboard',
            'website.topbar_help_visible' => $boolVal('topbar_help_visible'),
            'website.topbar_help_label' => trim((string) ($data['topbar_help_label'] ?? $existing['topbar_help_label'])) ?: 'Help & Support',
            'website.topbar_help_url' => trim((string) ($data['topbar_help_url'] ?? $existing['topbar_help_url'])) ?: '/contact',
            'website.topbar_partner_visible' => $boolVal('topbar_partner_visible'),
            'website.topbar_partner_label' => trim((string) ($data['topbar_partner_label'] ?? $existing['topbar_partner_label'])) ?: 'Become a Mistri',
            'website.topbar_partner_url' => trim((string) ($data['topbar_partner_url'] ?? $existing['topbar_partner_url'])) ?: '/partner',
            'website.search_enabled' => $boolVal('search_enabled'),
            'website.search_placeholder' => trim((string) ($data['search_placeholder'] ?? $existing['search_placeholder'])) ?: 'Search categories, subcategories, or services...',
            'website.search_limit' => (string) $searchLimit,
            'website.login_visible' => $boolVal('login_visible'),
            'website.login_label' => trim((string) ($data['login_label'] ?? $existing['login_label'])) ?: 'Login',
            'website.register_visible' => $boolVal('register_visible'),
            'website.register_label' => trim((string) ($data['register_label'] ?? $existing['register_label'])) ?: 'Register',
            'website.app_promo_enabled' => $boolVal('app_promo_enabled'),
            'website.app_promo_heading' => trim((string) ($data['app_promo_heading'] ?? $existing['app_promo_heading'])) ?: 'Get the Mistri Da App',
            'website.app_promo_description' => trim((string) ($data['app_promo_description'] ?? $existing['app_promo_description'])) ?: 'Book services, track your bookings, and explore verified local professionals from anywhere.',
            'website.app_promo_image_path' => trim((string) ($data['app_promo_image_path'] ?? $existing['app_promo_image_path'])) ?: 'images/website/app-mockup.jpg',
            'website.app_promo_download_url' => trim((string) ($data['app_promo_download_url'] ?? $existing['app_promo_download_url'])),
            'website.app_promo_button_label' => trim((string) ($data['app_promo_button_label'] ?? $existing['app_promo_button_label'])) ?: 'Download the App',
            'website.app_promo_coming_soon_label' => trim((string) ($data['app_promo_coming_soon_label'] ?? $existing['app_promo_coming_soon_label'])) ?: 'Coming Soon',
        ];

        foreach ($pairs as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['group' => 'website', 'key' => $key],
                ['value' => $value, 'is_public' => true]
            );
        }

        $this->activityLogger->log('cms_settings.updated', 'Updated website & header settings', $actor);
    }

    /**
     * @return array<string, mixed>
     */
    public function getSeoSettings(): array
    {
        $rows = SystemSetting::query()->where('group', 'seo')->pluck('value', 'key');

        return [
            'default_title' => (string) ($rows['seo.default_title'] ?? 'Mistri Da — Verified Home Services'),
            'default_description' => (string) ($rows['seo.default_description'] ?? 'Book verified electricians, plumbers, carpenters, and home repair technicians.'),
            'default_keywords' => (string) ($rows['seo.default_keywords'] ?? 'mistri da, home services, electrician, plumber'),
            'og_image_path' => (string) ($rows['seo.og_image_path'] ?? ''),
            'robots_txt' => (string) ($rows['seo.robots_txt'] ?? "User-agent: *\nDisallow: /admin\nDisallow: /api\n"),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveSeoSettings(array $data, User $actor): void
    {
        $pairs = [
            'seo.default_title' => trim((string) ($data['default_title'] ?? 'Mistri Da')),
            'seo.default_description' => trim((string) ($data['default_description'] ?? '')),
            'seo.default_keywords' => trim((string) ($data['default_keywords'] ?? '')),
            'seo.og_image_path' => trim((string) ($data['og_image_path'] ?? '')),
            'seo.robots_txt' => trim((string) ($data['robots_txt'] ?? "User-agent: *\nDisallow: /admin\nDisallow: /api\n")),
        ];

        foreach ($pairs as $key => $value) {
            SystemSetting::query()->updateOrCreate(
                ['group' => 'seo', 'key' => $key],
                ['value' => $value, 'is_public' => true]
            );
        }

        $this->activityLogger->log('cms_seo.updated', 'Updated global SEO & robots.txt settings', $actor);
    }

    public function buildSitemapXml(): string
    {
        $baseUrl = rtrim(url('/'), '/');
        $urls = [
            ['loc' => $baseUrl.'/', 'lastmod' => now()->toAtomString()],
            ['loc' => $baseUrl.'/services', 'lastmod' => now()->toAtomString()],
            ['loc' => $baseUrl.'/offers', 'lastmod' => now()->toAtomString()],
            ['loc' => $baseUrl.'/contact', 'lastmod' => now()->toAtomString()],
        ];

        $pages = CmsPage::query()->where('status', 'published')->orderBy('id')->get(['slug', 'updated_at']);
        foreach ($pages as $page) {
            $urls[] = [
                'loc' => $baseUrl.'/'.$page->slug,
                'lastmod' => ($page->updated_at ?? now())->toAtomString(),
            ];
        }

        $categories = \App\Models\ServiceCategory::query()
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['slug', 'updated_at']);
        foreach ($categories as $category) {
            $urls[] = [
                'loc' => $baseUrl.'/services/'.$category->slug,
                'lastmod' => ($category->updated_at ?? now())->toAtomString(),
            ];
        }

        $services = \App\Models\Service::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('is_active', true))
            ->where(function ($q): void {
                $q->whereNull('subcategory_id')
                    ->orWhereHas('subcategory', fn ($sub) => $sub->where('is_active', true));
            })
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['slug', 'updated_at']);
        foreach ($services as $service) {
            $urls[] = [
                'loc' => $baseUrl.'/services/'.$service->slug.'/mistris',
                'lastmod' => ($service->updated_at ?? now())->toAtomString(),
            ];
        }

        $xml = ['<?xml version="1.0" encoding="UTF-8"?>', '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'];
        foreach ($urls as $u) {
            $loc = htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $mod = htmlspecialchars($u['lastmod'], ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml[] = "  <url><loc>{$loc}</loc><lastmod>{$mod}</lastmod></url>";
        }
        $xml[] = '</urlset>';

        return implode("\n", $xml);
    }

    public function paginateInquiries(array $filters = [], int $perPage = 15): LengthAwarePaginator
    {
        return ContactInquiry::query()
            ->with('assignee:id,name')
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', (string) $filters['status']))
            ->when(($s = trim((string) ($filters['search'] ?? ''))) !== '', fn ($q) => $q->where(function ($sub) use ($s): void {
                $sub->where('inquiry_number', 'like', "%{$s}%")
                    ->orWhere('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('subject', 'like', "%{$s}%");
            }))
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * @return array<string, mixed>
     */
    public function getDashboardStats(): array
    {
        $this->ensureInitialContent();

        return [
            'published_pages' => CmsPage::query()->where('status', 'published')->count(),
            'draft_pages' => CmsPage::query()->where('status', 'draft')->count(),
            'enabled_sections' => CmsHomepageSection::query()->where('is_enabled', true)->count(),
            'active_banners' => PromotionalBanner::query()->where('is_active', true)->count(),
            'media_assets' => CmsMediaAsset::query()->count(),
            'featured_testimonials' => Review::query()->where('status', 'approved')->where('is_featured_testimonial', true)->count(),
            'new_inquiries' => ContactInquiry::query()->where('status', 'new')->count(),
        ];
    }

    public static function defaultPrivacyPolicyContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This Privacy Policy explains how <strong>{{company_name}}</strong> (operating <strong>Mistri Da</strong> as a proprietorship at {{website_url}}) collects, uses, stores, and protects information when you use the Mistri Da website, customer portal, Mistri partner portal, mobile WebView applications, or API services.</p>

<h2>1. Information We Collect</h2>
<ul>
  <li><strong>Account &amp; Registration Information:</strong> Name, mobile phone number, optional email address, account role (Customer or Mistri), and optional customer profile fields such as alternate phone number, gender, and date of birth.</li>
  <li><strong>Mobile OTP &amp; Authentication Data:</strong> One-time verification passwords (stored hashed), OTP channel and purpose, verification timestamps, IP address, user-agent, and device registration tokens when using mobile app APIs.</li>
  <li><strong>Booking &amp; Service Location Information:</strong> Selected service and Mistri, scheduled date and time, service problem description, saved service addresses (label, recipient name, phone, street address, landmark, city, state, pincode, and service area), and coordinates submitted when you choose "Detect My Location".</li>
  <li><strong>Mistri Partner &amp; KYC Information:</strong> Provider code, professional bio, years of experience, gender (used solely to display a standardized illustrated avatar), qualified categories and skills, service-specific pricing, service areas, availability slots, and KYC verification documents submitted for Admin review.</li>
  <li><strong>Payment &amp; Transaction Records:</strong> Itemized booking pricing snapshots (service charge, applicable inspection fee, add-ons, discounts, and total), payment method (such as Pay on Service or configured gateway), payment status, transaction references, and Mistri earnings/payout records.</li>
  <li><strong>Communications, Reviews &amp; Support:</strong> In-app notifications, customer ratings and reviews on completed bookings, contact inquiries, and support tickets with uploaded attachments.</li>
</ul>

<h2>2. How We Use Information</h2>
<ul>
  <li>Create and activate verified customer and Mistri accounts via mobile OTP and prevent duplicate or unauthorized registrations.</li>
  <li>Determine Mistri eligibility by skill, verification status, availability, and service area, and fulfill customer-selected bookings.</li>
  <li>Calculate transparent service pricing, track booking status updates, and record Pay on Service or online payment statuses.</li>
  <li>Deliver booking notifications, respond to contact inquiries and support tickets, and maintain platform security and immutable audit logs.</li>
</ul>

<h2>3. Data Sharing &amp; Privacy Protections</h2>
<ul>
  <li><strong>With Your Selected Mistri:</strong> When you book a service, your booking details, service address, schedule, and problem description are shared with the Mistri you selected to perform the job.</li>
  <li><strong>Mistri Privacy on Public Pages:</strong> Public listings and Mistri profiles use standardized illustrated avatars rather than personal Mistri photographs, and do not expose personal phone numbers, private addresses, or KYC documents.</li>
  <li><strong>Location &amp; Service Providers:</strong> If you use "Detect My Location", your browser coordinates are used to look up your city via the configured reverse-geocoding service. Where configured by the administrator, SMS/OTP or payment gateway providers receive only the data required to deliver verification codes or process transactions.</li>
  <li><strong>No Sale of Personal Data:</strong> Mistri Da does not sell customer or Mistri personal information.</li>
</ul>

<h2>4. Data Storage, Security &amp; Retention</h2>
<ul>
  <li>Passwords and OTP codes are stored using cryptographic hashes, integration credentials are stored encrypted, and KYC documents and booking/support attachments are stored privately with role- and ownership-based access controls.</li>
  <li>{{company_name}} retains personal information only for as long as reasonably necessary to provide and administer services, maintain user and partner accounts, process bookings and transactions, maintain business and financial records, resolve disputes, protect platform security, and comply with applicable legal obligations.</li>
  <li>The applicable retention period may vary depending on the nature of the information and the purpose for which it was collected. When information is no longer required, it will be securely deleted, anonymised, or otherwise handled in accordance with applicable legal requirements and legitimate record-retention obligations.</li>
</ul>

<h2>5. Your Rights &amp; Contact / Grievance Process</h2>
<p>You may review and manage your saved addresses, bookings, and payment history from your Customer Profile, or request data correction or account deletion via our <a href="/contact">Contact Us</a> page. For privacy inquiries or grievances, contact our <strong>Grievance Officer</strong> at <strong>{{company_name}}</strong>: Email <a href="mailto:{{contact_email}}">{{contact_email}}</a>, Phone <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a>, Address: {{contact_address}}.</p>
HTML;
    }

    public static function defaultTermsAndConditionsContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>Welcome to <strong>Mistri Da</strong>, operated by <strong>{{company_name}}</strong> (a proprietorship having its principal place of business at {{contact_address}}). By accessing or using the Mistri Da website ({{website_url}}), customer portal, Mistri partner portal, mobile WebView applications, or APIs, you agree to these Terms &amp; Conditions.</p>

<h2>1. Platform Role &amp; Acceptance</h2>
<p>Mistri Da is a customer-choice home and local services marketplace connecting customers with independent, verified service professionals ("Mistris"). By registering, browsing services, or placing a booking, you accept these Terms.</p>

<h2>2. Customer Account &amp; OTP Verification</h2>
<ul>
  <li>Customer accounts are registered and verified using mobile one-time passwords (OTP). Duplicate accounts for the same mobile number are not permitted.</li>
  <li>You are responsible for keeping your account details accurate and safeguarding access to your mobile device and active sessions.</li>
</ul>

<h2>3. Customer Responsibilities</h2>
<ul>
  <li>Provide accurate contact details, service address, service area, and problem description when creating a booking.</li>
  <li>Ensure safe, reasonable access to the service location at the scheduled date and time.</li>
  <li>Pay applicable charges honestly upon service completion under Pay on Service or via a configured payment method.</li>
</ul>

<h2>4. Mistri Partner Responsibilities</h2>
<ul>
  <li>Mistris must complete identity/KYC verification, category and skill verification, and service-area configuration before appearing as eligible professionals.</li>
  <li>Mistris are responsible for maintaining accurate service-specific pricing, availability status, and delivering services professionally and safely.</li>
</ul>

<h2>5. Service Categories, Discovery &amp; Customer Selection</h2>
<ul>
  <li>Categories, subcategories, and services are displayed based on active catalog configuration and the availability of eligible, verified Mistris in the selected location.</li>
  <li>Mistri Da operates strictly on <strong>customer choice</strong>: you inspect eligible Mistris' profiles, ratings (when available), experience, and service-specific pricing, and you choose your preferred Mistri.</li>
</ul>

<h2>6. Booking Request, Acceptance, Rejection &amp; Expiry</h2>
<ul>
  <li>Submitting a booking sends a request directly to the specific Mistri you selected.</li>
  <li>The selected Mistri may accept or reject the request. <strong>Mistri Da does not silently reassign a rejected or expired booking to another Mistri.</strong></li>
  <li>Pending booking requests that are not acted upon within the configured response window (60 minutes) expire automatically, and you may select another available Mistri.</li>
</ul>

<h2>7. Service Pricing, Inspection Fees &amp; Pay on Service</h2>
<ul>
  <li>Service charges are based on the selected Mistri's configured service-specific price (or clearly indicated where pricing is set per Mistri) together with any configured inspection fee greater than zero and selected add-ons, recalculated securely on the server at booking confirmation.</li>
  <li>Under <strong>Pay on Service</strong>, no online advance payment is collected; payment is payable after the service is completed and remains marked Pending until genuinely collected and recorded.</li>
  <li>Where an inspection fee greater than zero is displayed before booking confirmation, it forms part of the disclosed pricing breakdown; any inspection or visit charge upon post-diagnosis refusal is governed by the service listing and the <a href="/cancellation-and-refund-policy">Cancellation &amp; Refund Policy</a>.</li>
</ul>

<h2>8. Cancellation, Completion &amp; Disputes</h2>
<ul>
  <li>Customers may cancel eligible bookings prior to service start in accordance with the <a href="/cancellation-and-refund-policy">Cancellation &amp; Refund Policy</a>.</li>
  <li>Only the assigned Mistri (or an authorized administrator) may mark an in-progress booking as completed.</li>
  <li>Service complaints, disputes, and refund requests may be submitted through Mistri Da support for review.</li>
</ul>

<h2>9. Reviews, Prohibited Activities &amp; Account Action</h2>
<ul>
  <li>Customers may submit honest ratings and reviews for completed bookings. Reviews are subject to moderation.</li>
  <li>Users must not submit false bookings, bypass platform eligibility or payment workflows, harass other users, upload unlawful KYC/support files, or attempt unauthorized access to platform APIs or admin controls.</li>
  <li>Mistri Da may suspend or deactivate accounts that violate these Terms or fail verification/security checks.</li>
</ul>

<h2>10. Limitations, Warranty, Governing Law &amp; Contact</h2>
<ul>
  <li>Personal data is handled in accordance with our <a href="/privacy-policy">Privacy Policy</a>.</li>
  <li><strong>Limitation of Liability:</strong> {{company_name}} does not exclude or restrict any liability that cannot legally be excluded under applicable law. Subject to applicable law, the platform is not responsible for indirect, incidental, or consequential losses arising from circumstances beyond its reasonable control. The platform&rsquo;s responsibilities relating to bookings, payments, customer support, and partner coordination are distinct from the actual workmanship and service obligations of independent service providers.</li>
  <li><strong>Warranty &amp; Guarantee:</strong> No blanket warranty or guarantee is promised for all services. Any service warranty, workmanship guarantee, parts warranty, or repair guarantee is expressly communicated for the particular service where offered, including its applicable conditions and exclusions. Nothing in these Terms removes any consumer rights or statutory protections available under applicable law.</li>
  <li><strong>Governing Law &amp; Jurisdiction:</strong> These Terms shall be governed by the laws of India. Subject to mandatory statutory jurisdiction and applicable consumer protection laws, courts having competent jurisdiction at Ranaghat, Nadia, West Bengal shall have jurisdiction over disputes arising from these Terms.</li>
  <li>For questions or complaints, contact <a href="mailto:{{contact_email}}">{{contact_email}}</a>, call <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a>, or visit our <a href="/contact">Contact Us</a> page.</li>
</ul>
HTML;
    }

    public static function defaultCancellationAndRefundContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This Cancellation &amp; Refund Policy explains how booking cancellations, Mistri rejections, booking expiries, Pay on Service bookings, online payment refunds, and partner wallet recharges are handled on <strong>Mistri Da</strong>, operated by <strong>{{company_name}}</strong>.</p>

<h2>1. Customer Booking Cancellation</h2>
<ul>
  <li><strong>Before Service Starts (Pending, Accepted, or Confirmed):</strong> You may cancel an eligible booking through My Bookings with a valid cancellation reason before the job is marked In Progress.</li>
  <li><strong>After Service Starts (In Progress) or Completion:</strong> Self-service cancellation is not available once a Mistri has started or completed the service. Please contact Mistri Da support for assistance.</li>
  <li>Eligible cancellations submitted prior to work start do not incur an online cancellation penalty under Pay on Service.</li>
</ul>

<h2>2. Mistri Rejection &amp; Booking Expiry</h2>
<ul>
  <li>If your selected Mistri rejects a pending booking request, Mistri Da records the rejection reason, keeps your booking history transparent, and does <strong>not</strong> silently reassign your booking to another Mistri. You can immediately choose another eligible Mistri.</li>
  <li>Pending requests not accepted within the 60-minute response window expire automatically. No Pay on Service charge is collected for rejected or expired bookings.</li>
</ul>

<h2>3. Customer or Mistri Unavailability</h2>
<ul>
  <li><strong>Customer Unavailable at Scheduled Time:</strong> If you are unavailable at the scheduled slot, please cancel or coordinate rescheduling before the Mistri begins work. Repeated no-shows may result in booking restrictions.</li>
  <li><strong>Mistri Unavailable or Unable to Complete Service:</strong> If the selected Mistri cannot fulfill or complete the booking, you may report the issue via support to reschedule or select another eligible Mistri.</li>
</ul>

<h2>4. Pay on Service Payment Handling</h2>
<ul>
  <li>For <strong>Pay on Service</strong> bookings, no advance payment is collected online. If a booking is cancelled, rejected, or expires before completion, no online refund is required because payment remains Pending until collected after completion.</li>
</ul>

<h2>5. Online Payment Refund Handling (When Enabled)</h2>
<ul>
  <li><strong>Customer Refund Policy:</strong> The default payment method on Mistri Da is <strong>Pay on Service</strong>. Online payment may be available when the Admin enables a supported payment gateway.</li>
  <li>If a customer makes an online payment for a booking and the service is not provided, or the booking cannot be fulfilled by the platform or assigned service partner, the customer becomes eligible for a refund according to the applicable circumstances.</li>
  <li>Eligible online payments are refunded through the original payment method wherever supported, with a tracked refund reference number.</li>
  <li>Refund processing time follows the relevant payment gateway and banking provider's actual processing timeline.</li>
  <li>Supported refund tracking statuses include <strong>Initiated</strong>, <strong>Processing</strong>, <strong>Completed</strong>, and <strong>Failed</strong> where supported by the gateway.</li>
  <li><strong>Distinction of Cases:</strong> Service cancellation before work start, unsuccessful/expired booking, completed service, and payment failure are handled separately according to their actual booking and payment status.</li>
</ul>

<h2>6. Partner Wallet Recharge Policy</h2>
<ul>
  <li><strong>Partner Policy:</strong> Service partners (Mistris) may recharge their wallet before using applicable paid platform services.</li>
  <li>Partner wallet recharge is <strong>not</strong> covered by the Customer refund policy and is generally <strong>non-refundable</strong>.</li>
  <li>Duplicate, incorrect, or disputed wallet transactions may be submitted for administrative review and corrected where appropriate after verification.</li>
</ul>

<h2>7. Inspection Fee Treatment</h2>
<ul>
  <li>Where a service configures an inspection fee greater than zero, it is displayed transparently in the checkout breakdown before booking confirmation and applies to diagnostic visits as disclosed at checkout.</li>
</ul>

<h2>8. Disputes, Escalation &amp; Support Contact</h2>
<p>If you experience a service quality issue, delayed refund, or billing discrepancy, please contact <strong>{{company_name}}</strong> through our <a href="/contact">Contact Us</a> page, email <a href="mailto:{{contact_email}}">{{contact_email}}</a>, or call <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a> with your booking or transaction reference.</p>
HTML;
    }

    /**
     * Resolve centralized company contact tokens in CMS/legal HTML at render time.
     */
    public function resolveCompanyTokens(string $html): string
    {
        $business = app(\App\Services\BusinessContactService::class)->get();
        $ws = $this->getWebsiteSettings();
        $companyName = e($business['business_name']);
        $email = e($business['email']);
        $phone = e($business['phone_international']);
        $phoneHref = e(preg_replace('/[^+\d]/', '', $business['phone_international']) ?: '+917029737769');
        $address = e($business['full_address']);
        $pin = trim($business['pin_code']);
        $pinLine = ($pin !== '' && ! str_contains($address, $pin)) ? ' – PIN '.e($pin) : '';
        $websiteUrl = e($business['website_url']);
        $officerName = trim((string) ($ws['grievance_officer_name'] ?? ''));
        $officerDesig = trim((string) ($ws['grievance_officer_designation'] ?? ''));
        $officerLine = $officerName !== ''
            ? e($officerName).($officerDesig !== '' ? ' ('.e($officerDesig).')' : '')
            : 'Grievance Officer, '.$companyName;

        return strtr($html, [
            '{{company_name}}' => $companyName,
            '{{contact_email}}' => $email,
            '{{contact_phone}}' => $phone,
            '{{contact_phone_href}}' => $phoneHref,
            '{{contact_address}}' => $address,
            '{{contact_pin_line}}' => $pinLine,
            '{{website_url}}' => $websiteUrl,
            '{{grievance_officer_line}}' => $officerLine,
        ]);
    }

    public static function defaultPaymentPolicyContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This Payment Policy explains accepted payment methods, Pay on Service, Admin-enabled online payment gateways, transaction verification, and dispute handling on <strong>Mistri Da</strong>, operated by <strong>{{company_name}}</strong> (a proprietorship).</p>
<h2>1. Default Payment Method: Pay on Service</h2>
<ul>
  <li><strong>Pay on Service</strong> is the default payment method on Mistri Da. No online advance payment is collected unless an online payment gateway is explicitly enabled by the Admin.</li>
  <li>For Pay on Service bookings, payment is settled directly after service completion and recorded in your booking payment history.</li>
</ul>
<h2>2. Online Payment Availability</h2>
<ul>
  <li>Online payment is available only when the Admin enables and configures a supported payment gateway (such as Razorpay, PhonePe, or Cashfree) for bookings, subscriptions, or partner wallet recharges.</li>
  <li>All online payments undergo server-side verification and webhook validation before being marked Paid.</li>
</ul>
<h2>3. Failed &amp; Duplicate Transactions</h2>
<ul>
  <li>If a payment fails or is cancelled at the gateway, your booking or subscription is not activated as paid.</li>
  <li>In case of duplicate debits or gateway settlement delays, contact <a href="mailto:{{contact_email}}">{{contact_email}}</a> or <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a> with your payment reference ID for verification.</li>
</ul>
<h2>4. Refunds &amp; Contact</h2>
<p>Eligible customer refunds follow our <a href="/cancellation-and-refund-policy">Cancellation &amp; Refund Policy</a> and are processed to the original payment method according to the payment gateway and bank timeline.</p>
HTML;
    }

    public static function defaultServiceDeliveryPolicyContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This Service Delivery Policy outlines how home and local services are scheduled, assigned, delivered, and verified on <strong>Mistri Da</strong> ({{company_name}}).</p>
<h2>1. Booking Placement &amp; Partner Assignment</h2>
<ul>
  <li>Customers choose an eligible verified Mistri for their service area and preferred date/time slot.</li>
  <li>The selected Mistri must explicitly accept the booking within the configured response window (60 minutes).</li>
</ul>
<h2>2. Service Visit &amp; Customer Availability</h2>
<ul>
  <li>Customers must provide accurate service address details, GPS pin/area, and remain reachable during the scheduled slot.</li>
  <li>Partners track journey start, arrival, work start, and completion verification via OTP where enabled.</li>
</ul>
<h2>3. Inspection &amp; Diagnostic Fees</h2>
<ul>
  <li>Any applicable inspection, visit, or diagnostic fee must be clearly disclosed to the customer before the booking or inspection is confirmed. Where such a fee is applicable, the customer is informed of the amount and relevant conditions in advance.</li>
  <li>If no inspection fee has been disclosed and accepted before the service visit, no separate inspection fee will be charged solely because the customer decides not to proceed with the proposed repair or service.</li>
  <li>Any applicable charges must be consistent with the booking details and information communicated to the customer.</li>
</ul>
<h2>4. Delays, Rescheduling &amp; Unsuccessful Visits</h2>
<ul>
  <li>If a booking expires, is rejected, or cannot be completed, customers are notified and may select another eligible Mistri or contact support at <a href="mailto:{{contact_email}}">{{contact_email}}</a>.</li>
</ul>
HTML;
    }

    public static function defaultPartnerTermsContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>These Partner Terms &amp; Conditions govern independent service professionals (&ldquo;Mistris&rdquo; / &ldquo;Partners&rdquo;) registered on <strong>Mistri Da</strong>, operated by <strong>{{company_name}}</strong> (a proprietorship).</p>
<h2>1. Registration, KYC &amp; Verification</h2>
<ul>
  <li>Partners must submit accurate identity, address, bank, skill, and service-area details for Admin verification before receiving bookings.</li>
</ul>
<h2>2. Booking Acceptance &amp; Professional Conduct</h2>
<ul>
  <li>Partners must honor accepted bookings, arrive on time, maintain respectful customer safety standards, and perform services diligently.</li>
</ul>
<h2>3. Platform Fees &amp; Wallet Recharge</h2>
<ul>
  <li>Applicable platform commissions and wallet deductions are governed by configured commission rules.</li>
  <li>Partner wallet recharges are generally non-refundable and are not covered by the Customer refund policy. Disputed or duplicate transactions may be reviewed by Admin.</li>
</ul>
<h2>4. Suspension &amp; Dispute Resolution</h2>
<p>Violations of safety, pricing integrity, or platform policies may result in suspension or deactivation. For partner support, contact <a href="mailto:{{contact_email}}">{{contact_email}}</a> or <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a>.</p>
HTML;
    }

    public static function defaultUserAgreementContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This User Agreement governs customer account usage, booking obligations, and platform conduct on <strong>Mistri Da</strong> ({{company_name}}).</p>
<h2>1. Account Responsibility</h2>
<ul>
  <li>Customers are responsible for maintaining the confidentiality of their login credentials, OTPs, and booking verification codes.</li>
</ul>
<h2>2. Booking &amp; Payment Obligations</h2>
<ul>
  <li>Customers agree to provide accurate location/address details, cooperate during scheduled visits, and pay applicable charges for completed services.</li>
</ul>
<h2>3. Acceptable Use</h2>
<p>Misuse of the platform, fraudulent bookings, or abusive behavior toward service partners or support staff is strictly prohibited. Questions may be sent to <a href="mailto:{{contact_email}}">{{contact_email}}</a>.</p>
HTML;
    }

    public static function defaultDisclaimerContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This Disclaimer applies to the <strong>Mistri Da</strong> website, mobile WebView applications, and related services operated by <strong>{{company_name}}</strong> ({{website_url}}).</p>
<h2>1. Marketplace Role</h2>
<ul>
  <li>Mistri Da operates as a technology marketplace connecting customers with independent local service professionals (&ldquo;Mistris&rdquo;).</li>
</ul>
<h2>2. Service &amp; Liability Limitations</h2>
<ul>
  <li>While Mistri Da verifies partner onboarding documents and facilitates booking workflows, actual repair/service execution is performed by the selected independent Mistri.</li>
  <li>To the maximum extent permitted by applicable law, {{company_name}} is not liable for indirect or consequential damages arising from third-party service execution.</li>
</ul>
<h2>3. Contact</h2>
<p>For clarifications, contact <a href="mailto:{{contact_email}}">{{contact_email}}</a> or visit <a href="/contact">Contact Us</a>.</p>
HTML;
    }

    public static function defaultCookiePolicyContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>This Cookie Policy explains how <strong>Mistri Da</strong> ({{company_name}}) uses cookies and browser storage across {{website_url}} and our mobile WebView experience.</p>
<h2>1. Essential Cookies</h2>
<ul>
  <li>We use strictly necessary session and CSRF security cookies to keep you signed in, protect form submissions, and preserve your selected service location.</li>
</ul>
<h2>2. Preference &amp; WebView Storage</h2>
<ul>
  <li>Selected city/service-area preferences may be stored in session/cookies to filter eligible local Mistris accurately.</li>
</ul>
<h2>3. Managing Cookies</h2>
<p>You can clear or restrict cookies in your browser or Android app settings; disabling essential cookies may prevent login and booking checkout from functioning properly.</p>
HTML;
    }

    public static function defaultGrievanceRedressalContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p><strong>{{company_name}}</strong> (a proprietorship operating Mistri Da) is committed to resolving customer and partner grievances promptly and transparently.</p>
<h2>1. Official Company &amp; Grievance Contact</h2>
<ul>
  <li><strong>Designation:</strong> Grievance Officer</li>
  <li><strong>Organisation:</strong> {{company_name}}</li>
  <li><strong>Address:</strong> {{contact_address}}{{contact_pin_line}}</li>
  <li><strong>Support Email:</strong> <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
  <li><strong>Support Phone:</strong> <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a></li>
</ul>
<h2>2. How to Submit &amp; Track a Complaint</h2>
<ul>
  <li>Submit your complaint via the <a href="/contact">Contact Us</a> page or email <a href="mailto:{{contact_email}}">{{contact_email}}</a> with your Booking ID, registered mobile number, and issue summary.</li>
  <li>Registered users can also track support tickets and booking history through their account dashboard.</li>
</ul>
<h2>3. Escalation</h2>
<p>If a ticket remains unresolved, reply with your reference number and mark the subject as &ldquo;Escalation&rdquo; for senior administrative review.</p>
HTML;
    }

    public static function defaultContactAndLegalContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>
<p>Official corporate and support contact information for <strong>Mistri Da</strong>, operated by <strong>{{company_name}}</strong> (proprietorship).</p>
<h2>1. Company Identity</h2>
<ul>
  <li><strong>Legal / Company Name:</strong> {{company_name}}</li>
  <li><strong>Platform Brand:</strong> Mistri Da</li>
  <li><strong>Official Website:</strong> <a href="{{website_url}}">{{website_url}}</a></li>
</ul>
<h2>2. Registered Address &amp; Support Channels</h2>
<ul>
  <li><strong>Address:</strong> {{contact_address}}{{contact_pin_line}}</li>
  <li><strong>Email:</strong> <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
  <li><strong>Phone:</strong> <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a></li>
</ul>
<h2>3. Legal Policies Directory</h2>
<p>All Mistri Da policies—including our <a href="/privacy-policy">Privacy Policy</a>, <a href="/terms-and-conditions">Terms &amp; Conditions</a>, <a href="/cancellation-and-refund-policy">Cancellation &amp; Refund Policy</a>, <a href="/payment-policy">Payment Policy</a>, <a href="/grievance-redressal-policy">Grievance Redressal Policy</a>, and <a href="/safety-and-misconduct-policy">Safety, Misconduct, Harassment &amp; Personal Responsibility Policy</a>—are published in the Legal &amp; Policies section.</p>
HTML;
    }

    public static function defaultSafetyAndMisconductContent(): string
    {
        return <<<'HTML'
<p><strong>Effective Date:</strong> 01 January 2027 &bull; <strong>Last Updated:</strong> 01 January 2027</p>

<h2>1. Purpose and Scope</h2>
<p>{{company_name}} is committed to maintaining a respectful, safe, and professional environment for customers, service partners, and other platform users.</p>
<p>This policy applies to all customers, service partners, and individuals interacting through the Mistrida platform, including during booking, service visits, communications, and payment-related interactions.</p>

<h2>2. Expected Behaviour</h2>
<p>Both customers and service partners must:</p>
<ul>
  <li>Treat each other respectfully and professionally.</li>
  <li>Avoid abusive, insulting, threatening, or intimidating language.</li>
  <li>Respect personal boundaries, privacy, and property.</li>
  <li>Avoid discrimination, harassment, or unwanted physical contact.</li>
  <li>Follow applicable laws and reasonable safety instructions.</li>
  <li>Communicate honestly regarding service requirements, charges, and completion.</li>
</ul>

<h2>3. Prohibited Conduct</h2>
<p>The following conduct is strictly prohibited:</p>
<ul>
  <li>Verbal abuse, threats, intimidation, or harassment.</li>
  <li>Sexual harassment, inappropriate advances, or unwanted physical contact.</li>
  <li>Physical assault or attempts to cause physical harm.</li>
  <li>Theft, fraud, extortion, or intentional property damage.</li>
  <li>Entering restricted areas or using another person&rsquo;s property without permission.</li>
  <li>Demanding additional money through threats or coercion.</li>
  <li>Sharing another person&rsquo;s private information, photographs, or recordings without lawful permission.</li>
  <li>Any unlawful, abusive, discriminatory, or dangerous behaviour.</li>
</ul>
<p>These restrictions apply equally to customers and service partners.</p>

<h2>4. Individual Responsibility and Liability</h2>
<p>Each customer and service partner is individually responsible for their own conduct, decisions, communications, and actions.</p>
<p>A person who commits misconduct, causes physical injury, damages property, engages in harassment, commits fraud, or violates applicable law may be held personally responsible under applicable law.</p>
<p>{{company_name}} operates as a technology-enabled service facilitation platform. Unless expressly agreed otherwise or required by applicable law, the platform does not automatically assume responsibility for the independent personal conduct, unlawful acts, or misconduct of customers or service partners.</p>
<p>Nothing in this policy excludes or limits any liability, statutory obligation, or consumer right that cannot legally be excluded or limited under applicable Indian law.</p>

<h2>5. Property Damage, Injury and Personal Safety</h2>
<p>Customers and service partners must exercise reasonable care to avoid injury or damage to another person&rsquo;s property.</p>
<p>Any individual who causes damage, injury, or loss through their own unlawful conduct, negligence, or intentional actions may be responsible for the consequences under applicable law.</p>
<p>Affected individuals should preserve relevant evidence and contact appropriate emergency services or law enforcement authorities where necessary.</p>

<h2>6. Reporting Misconduct</h2>
<p>Any customer or service partner who experiences or witnesses misconduct may report the incident through:</p>
<ul>
  <li><strong>Email:</strong> <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
  <li><strong>Phone:</strong> <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a></li>
</ul>
<p>Reports should include relevant booking details, a description of the incident, and supporting evidence where available. {{company_name}} may review complaints, request additional information, and take reasonable platform-level action based on the available information.</p>

<h2>7. Platform Safety and Enforcement Actions</h2>
<p>Depending on the nature and seriousness of a reported incident, {{company_name}} may:</p>
<ul>
  <li>Issue warnings.</li>
  <li>Temporarily suspend an account.</li>
  <li>Restrict booking or service access.</li>
  <li>Suspend or terminate a service partner&rsquo;s platform access.</li>
  <li>Cancel or restrict a booking where reasonably necessary for safety.</li>
  <li>Preserve relevant records as permitted by applicable law.</li>
  <li>Cooperate with lawful requests from competent authorities.</li>
</ul>
<p>Platform action does not replace any legal remedy available to an affected person.</p>

<h2>8. Emergency Situations</h2>
<p>In situations involving immediate danger, physical violence, threats, or serious criminal conduct, affected individuals should prioritise their safety and contact the appropriate emergency services or law enforcement authorities without waiting for a response from {{company_name}}.</p>

<h2>9. No Waiver of Legal Rights</h2>
<p>Nothing in this policy is intended to waive, remove, or restrict any legal rights, consumer protections, or statutory remedies available to customers, service partners, or other affected individuals under applicable law.</p>

<h2>10. Contact Information</h2>
<ul>
  <li><strong>Organisation:</strong> {{company_name}}</li>
  <li><strong>Phone:</strong> <a href="tel:{{contact_phone_href}}">{{contact_phone}}</a></li>
  <li><strong>Email:</strong> <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
  <li><strong>Address:</strong> {{contact_address}}{{contact_pin_line}}</li>
  <li><strong>Website:</strong> <a href="{{website_url}}">{{website_url}}</a></li>
</ul>
HTML;
    }

    public const SOCIAL_PLATFORMS = [
        'facebook' => ['name' => 'Facebook', 'order' => 1],
        'instagram' => ['name' => 'Instagram', 'order' => 2],
        'youtube' => ['name' => 'YouTube', 'order' => 3],
        'linkedin' => ['name' => 'LinkedIn', 'order' => 4],
        'x' => ['name' => 'X (Twitter)', 'order' => 5],
        'whatsapp' => ['name' => 'WhatsApp', 'order' => 6],
    ];

    /**
     * @return array<string, array{platform: string, name: string, url: string, enabled: bool}>
     */
    public function getSocialMediaSettings(): array
    {
        $ws = $this->getWebsiteSettings();
        $result = [];

        foreach (self::SOCIAL_PLATFORMS as $platform => $meta) {
            $result[$platform] = [
                'platform' => $platform,
                'name' => $meta['name'],
                'url' => trim((string) ($ws["{$platform}_url"] ?? '')),
                'enabled' => (bool) ($ws["{$platform}_visible"] ?? true),
            ];
        }

        return $result;
    }

    /**
     * @return array<int, array{platform: string, name: string, url: string, order: int}>
     */
    public function getActiveSocialLinks(?string $placement = null): array
    {
        $ws = $this->getWebsiteSettings();
        $items = [];

        foreach (self::SOCIAL_PLATFORMS as $platform => $meta) {
            $globalEnabled = (bool) ($ws["{$platform}_visible"] ?? true);
            $isEnabled = $placement === 'footer'
                ? ($platform === 'whatsapp' ? $globalEnabled : (bool) ($ws["footer_{$platform}_visible"] ?? true))
                : $globalEnabled;

            $url = trim((string) ($ws["{$platform}_url"] ?? ''));
            $isValidUrl = $url !== ''
                && preg_match('/^https?:\/\//i', $url) === 1
                && filter_var($url, FILTER_VALIDATE_URL) !== false;

            if (! $isEnabled || ! $isValidUrl) {
                continue;
            }

            $items[] = [
                'platform' => $platform,
                'name' => $meta['name'],
                'url' => $url,
                'icon_visible' => $platform === 'whatsapp' ? true : (bool) ($ws["footer_{$platform}_icon_visible"] ?? true),
                'order' => (int) ($ws["footer_{$platform}_order"] ?? $meta['order']),
            ];
        }

        usort($items, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return $items;
    }

    /**
     * @param  array<string, array{url?: string|null, enabled?: bool}>  $platforms
     */
    public function saveSocialMediaSettings(array $platforms, User $actor): void
    {
        $pairs = [];

        foreach (array_keys(self::SOCIAL_PLATFORMS) as $platform) {
            $input = $platforms[$platform] ?? [];
            $rawUrl = trim((string) ($input['url'] ?? ''));
            if ($rawUrl !== '') {
                $this->sanitizeUrl($rawUrl);
            }

            $enabled = ! empty($input['enabled']) ? '1' : '0';
            $pairs["website.{$platform}_url"] = $rawUrl;
            $pairs["website.{$platform}_visible"] = $enabled;
            if ($platform !== 'whatsapp') {
                $pairs["website.footer_{$platform}_visible"] = $enabled;
            }
        }

        DB::transaction(function () use ($pairs): void {
            foreach ($pairs as $key => $value) {
                SystemSetting::query()->updateOrCreate(
                    ['group' => 'website', 'key' => $key],
                    ['value' => $value, 'is_public' => true]
                );
            }
        });

        $this->activityLogger->log('cms.social_media.updated', 'Updated global social media links and visibility.', $actor, null, [
            'platforms' => array_keys(self::SOCIAL_PLATFORMS),
        ]);
    }
}
