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
            'contact_email' => (string) ($rows['website.contact_email'] ?? ''),
            'contact_phone' => (string) ($rows['website.contact_phone'] ?? ''),
            'contact_address' => (string) ($rows['website.contact_address'] ?? ''),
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
            'copyright_text' => (string) ($rows['website.copyright_text'] ?? '© Mistri Da. All rights reserved.'),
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

        foreach (['facebook_url', 'instagram_url', 'youtube_url', 'linkedin_url', 'x_url', 'app_promo_download_url'] as $socialField) {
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
            'website.contact_email' => trim((string) ($data['contact_email'] ?? $existing['contact_email'])),
            'website.contact_phone' => trim((string) ($data['contact_phone'] ?? $existing['contact_phone'])),
            'website.contact_address' => trim((string) ($data['contact_address'] ?? $existing['contact_address'])),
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
<p>This Privacy Policy explains how <strong>Mistri Da</strong> collects, uses, stores, and protects information when you use the Mistri Da website, customer portal, Mistri partner portal, or API services. <em>(Pending final business owner legal review before publication.)</em></p>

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
  <li>Account, booking, payment, and audit records are retained as required to operate bookings, handle refunds or disputes, and meet applicable accounting and legal obligations. <em>(Specific retention durations to be confirmed by the business owner.)</em></li>
</ul>

<h2>5. Your Rights &amp; Contact / Grievance Process</h2>
<p>You may review and manage your saved addresses, bookings, and payment history from your Customer Profile. For data correction, account deletion, privacy inquiries, or grievance requests, please reach out through our <a href="/contact">Contact Us</a> page. <em>[Owner Approval Required: Insert official legal entity name, registered business address, support email/phone, designated Grievance Officer details, data retention periods, and Effective Date before publishing.]</em></p>
HTML;
    }

    public static function defaultTermsAndConditionsContent(): string
    {
        return <<<'HTML'
<p>Welcome to <strong>Mistri Da</strong>. By accessing or using the Mistri Da website, customer portal, Mistri partner portal, or APIs, you agree to these Terms &amp; Conditions. <em>[Owner Approval Required: Insert Effective Date and official legal entity name before publishing.]</em></p>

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
  <li><em>[Owner Approval Required: Confirm whether any inspection fee applies if the customer declines repair work after inspection.]</em></li>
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

<h2>10. Limitations, Privacy &amp; Contact</h2>
<ul>
  <li>Personal data is handled in accordance with our <a href="/privacy-policy">Privacy Policy</a>.</li>
  <li><em>[Owner Approval Required: Confirm statutory limitation of liability, governing law/jurisdiction, warranty/guarantee disclaimers, and official contact / grievance officer details.]</em></li>
  <li>For questions or complaints, please use our <a href="/contact">Contact Us</a> page.</li>
</ul>
HTML;
    }

    public static function defaultCancellationAndRefundContent(): string
    {
        return <<<'HTML'
<p>This Cancellation &amp; Refund Policy explains how booking cancellations, Mistri rejections, booking expiries, Pay on Service bookings, and refunds are handled on <strong>Mistri Da</strong>. <em>[Owner Approval Required: Insert Effective Date and confirm pending business rules below before publishing.]</em></p>

<h2>1. Customer Booking Cancellation</h2>
<ul>
  <li><strong>Before Service Starts (Pending, Accepted, or Confirmed):</strong> You may cancel an eligible booking through My Bookings with a valid cancellation reason before the job is marked In Progress.</li>
  <li><strong>After Service Starts (In Progress) or Completion:</strong> Self-service cancellation is not available once a Mistri has started or completed the service. Please contact Mistri Da support for assistance.</li>
  <li><em>[Owner Approval Required: Specify whether any cancellation window cutoff or cancellation fee applies when cancelling after Mistri acceptance.]</em></li>
</ul>

<h2>2. Mistri Rejection &amp; Booking Expiry</h2>
<ul>
  <li>If your selected Mistri rejects a pending booking request, Mistri Da records the rejection reason, keeps your booking history transparent, and does <strong>not</strong> silently reassign your booking to another Mistri. You can immediately choose another eligible Mistri.</li>
  <li>Pending requests not accepted within the 60-minute response window expire automatically. No Pay on Service charge is collected for rejected or expired bookings.</li>
</ul>

<h2>3. Customer or Mistri Unavailability</h2>
<ul>
  <li><strong>Customer Unavailable at Scheduled Time:</strong> <em>[Owner Approval Required: Define rescheduling, no-show handling, and whether an inspection/visit charge applies if the customer is unavailable at the scheduled slot.]</em></li>
  <li><strong>Mistri Unavailable or Unable to Complete Service:</strong> If the selected Mistri cannot fulfill or complete the booking, you may report the issue via support to reschedule or select another eligible Mistri.</li>
</ul>

<h2>4. Pay on Service Payment Handling</h2>
<ul>
  <li>For <strong>Pay on Service</strong> bookings, no advance payment is collected online. If a booking is cancelled, rejected, or expires before completion, no online refund is required because payment remains Pending until collected after completion.</li>
</ul>

<h2>5. Online Payment Refund Handling (When Enabled)</h2>
<ul>
  <li>Where an online payment gateway is enabled and a payment has been marked Paid or Partially Refunded, eligible refund requests are submitted for administrative review, approval, and processing against the remaining refundable balance.</li>
  <li>Approved refunds are processed against the original payment record with a tracked refund reference number. <em>[Owner Approval Required: Confirm standard refund eligibility criteria and expected bank/gateway settlement timeline in business days.]</em></li>
</ul>

<h2>6. Inspection Fee Treatment</h2>
<ul>
  <li>Where a service configures an inspection fee greater than zero, it is displayed transparently in the checkout breakdown before booking confirmation.</li>
  <li><em>[Owner Approval Required: Confirm whether the inspection fee is waived, adjusted against the final repair bill, or remains payable if the customer declines repair work after diagnosis.]</em></li>
</ul>

<h2>7. Disputes, Escalation &amp; Support Contact</h2>
<p>If you experience a service quality issue, billing discrepancy, or refund concern, please reach out through our <a href="/contact">Contact Us</a> page with your booking number. <em>[Owner Approval Required: Insert official support email, phone number, and Grievance Officer details.]</em></p>
HTML;
    }
}
