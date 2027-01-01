<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Website\Index as WebsiteIndex;
use App\Models\Booking;
use App\Models\CmsHomepageSection;
use App\Models\CmsPage;
use App\Models\MistriProfile;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2WebsiteCmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeUser(string $role, string $suffix): User
    {
        $user = User::factory()->create([
            'phone' => '+9197777'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_permissions_pages_xss_sanitization_draft_gating_and_sitemap(): void
    {
        $admin = $this->makeUser('admin', '00001');
        $staff = $this->makeUser('staff', '00002');
        $customer = $this->makeUser('customer', '00003');

        $this->actingAs($customer, 'web')->get('/admin/website')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/website')->assertForbidden();
        $this->actingAs($admin, 'web')->get('/admin/website')->assertOk();

        Sanctum::actingAs($staff, ['staff']);
        $this->getJson('/api/v1/admin/website/pages')->assertForbidden();

        Sanctum::actingAs($admin, ['admin']);

        // Create draft page with <script> tag -> XSS stripped, draft hidden from public
        $pageResp = $this->postJson('/api/v1/admin/website/pages', [
            'title' => 'Safety Guide',
            'slug' => 'safety-guide',
            'content' => '<p>Follow safety rules.</p><script>alert(1)</script>',
            'status' => 'draft',
            'seo_title' => 'Safety Guide | Mistri Da',
        ])->assertStatus(201);

        $pageId = (int) $pageResp->json('data.id');
        $this->assertStringNotContainsString('<script>', (string) $pageResp->json('data.content'));

        // Draft page is 404 publicly & excluded from sitemap
        $this->get('/safety-guide')->assertNotFound();
        $this->get('/pages/safety-guide')->assertNotFound();
        $this->getJson('/api/v1/website/pages/safety-guide')->assertNotFound();

        $sitemapDraft = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('/safety-guide', $sitemapDraft);
        $this->assertStringNotContainsString('/admin', $sitemapDraft);
        $this->assertStringNotContainsString('/api', $sitemapDraft);

        // Publish page -> visible publicly at clean canonical URL & legacy URL redirects
        $this->postJson("/api/v1/admin/website/pages/{$pageId}/publish")->assertOk();
        $this->get('/safety-guide')->assertOk()->assertSee('Safety Guide');
        $this->get('/pages/safety-guide')->assertStatus(301)->assertRedirect(url('/safety-guide'));
        $this->getJson('/api/v1/website/pages/safety-guide')->assertOk()->assertJsonPath('data.slug', 'safety-guide');
        $this->assertStringContainsString('/safety-guide', $this->get('/sitemap.xml')->getContent());
        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin');
    }

    public function test_homepage_navigation_media_testimonials_and_contact_rate_limiting(): void
    {
        Storage::fake('public');

        $admin = $this->makeUser('admin', '10001');
        $customer = $this->makeUser('customer', '10002');
        $mistri = $this->makeUser('mistri', '10003');
        MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => 'MST-CMS-1',
            'verification_status' => MistriVerificationStatus::Verified,
        ]);

        Sanctum::actingAs($admin, ['admin']);

        // Unsafe navigation URL rejected
        $this->postJson('/api/v1/admin/website/navigation', [
            'location' => 'header',
            'label' => 'Evil',
            'url' => 'javascript:alert(1)',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/admin/website/navigation', [
            'location' => 'header',
            'label' => 'Offers',
            'url' => '/pages/faq',
            'is_visible' => true,
            'display_order' => 10,
        ])->assertStatus(201);

        // Media upload & safe delete guard
        $mediaResp = $this->postJson('/api/v1/admin/website/media', [
            'file' => UploadedFile::fake()->image('hero.png', 800, 400),
            'alt_text' => 'Hero Banner',
            'folder' => 'banners',
        ])->assertStatus(201);
        $mediaId = (int) $mediaResp->json('data.id');
        $mediaPath = (string) $mediaResp->json('data.file_path');

        // Reference media in a page -> deletion blocked
        CmsPage::query()->create([
            'title' => 'Media Ref Page',
            'slug' => 'media-ref-page',
            'content' => '<p>Ref</p>',
            'featured_image_path' => $mediaPath,
            'status' => 'published',
        ]);
        $this->deleteJson("/api/v1/admin/website/media/{$mediaId}")->assertUnprocessable();

        // Homepage section update & publish
        $hero = CmsHomepageSection::query()->where('section_key', 'hero')->first();
        if (! $hero) {
            $this->get('/')->assertOk();
            $hero = CmsHomepageSection::query()->where('section_key', 'hero')->firstOrFail();
        }
        $this->putJson("/api/v1/admin/website/homepage/{$hero->id}", [
            'title' => 'Updated Mistri Da Hero',
            'subtitle' => 'Fast home repairs',
            'is_enabled' => true,
            'publish_now' => true,
        ])->assertOk();

        $this->get('/')->assertOk()->assertSee('Updated Mistri Da Hero');
        $this->getJson('/api/v1/website/homepage')->assertOk();

        // Testimonials: pending review blocked, approved review allowed
        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $srv = Service::create(['category_id' => $cat->id, 'name' => 'Pipe Fix', 'slug' => 'pipe-fix', 'pricing_type' => 'fixed', 'base_price' => 300, 'is_active' => true]);
        $booking = Booking::query()->create([
            'booking_number' => 'BK-CMS-1',
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $srv->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['line' => 'Kolkata'],
            'problem_description' => 'Pipe leak',
            'service_name_snapshot' => 'Pipe Fix',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 300,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'estimated_total_snapshot' => 300,
            'request_expires_at' => now()->addHour(),
        ]);

        $pendingReview = Review::query()->create([
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $srv->id,
            'rating' => 5,
            'comment' => 'Pending review',
            'status' => 'pending',
        ]);

        $this->patchJson("/api/v1/admin/website/testimonials/{$pendingReview->id}", [
            'is_featured_testimonial' => true,
            'testimonial_order' => 1,
        ])->assertUnprocessable();

        $pendingReview->update(['status' => 'approved']);
        $this->patchJson("/api/v1/admin/website/testimonials/{$pendingReview->id}", [
            'is_featured_testimonial' => true,
            'testimonial_order' => 1,
        ])->assertOk();

        $this->getJson('/api/v1/website/testimonials')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Public contact inquiry + admin in-app notification + rate limit (5/min)
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/website/inquiries', [
                'name' => 'Visitor '.$i,
                'email' => "visitor{$i}@example.test",
                'subject' => 'Service Inquiry '.$i,
                'message' => 'I would like to know more about AC servicing.',
            ])->assertStatus(201);
        }
        $this->postJson('/api/v1/website/inquiries', [
            'name' => 'Visitor 6',
            'email' => 'visitor6@example.test',
            'subject' => 'Rate limited',
            'message' => 'This 6th request should be rate limited.',
        ])->assertStatus(429);

        $this->assertSame(5, \Illuminate\Support\Facades\DB::table('notifications')->where('notifiable_id', $admin->id)->count());

        // Livewire Admin Website UI renders across tabs
        $this->actingAs($admin, 'web');
        Livewire::test(WebsiteIndex::class)
            ->assertSee('Website & CMS', false)
            ->set('activeTab', 'homepage')
            ->set('activeTab', 'pages')
            ->set('activeTab', 'navigation')
            ->set('activeTab', 'footer')
            ->set('activeTab', 'banners')
            ->set('activeTab', 'media')
            ->set('activeTab', 'testimonials')
            ->set('activeTab', 'seo')
            ->set('activeTab', 'inquiries')
            ->set('activeTab', 'settings')
            ->assertSee('Website & Footer Settings', false);
    }

    public function test_all_three_legal_policy_pages_seed_as_draft_and_render_cleanly_when_published(): void
    {
        $admin = $this->makeUser('super_admin', '00099');
        $cms = app(\App\Services\Admin\WebsiteCmsService::class);
        $cms->ensureInitialContent();

        $cases = [
            'privacy-policy' => [
                'heading' => 'Privacy Policy',
                'snippets' => ['1. Information We Collect', 'Pay on Service', 'Mistri Privacy on Public Pages'],
            ],
            'terms-and-conditions' => [
                'heading' => 'Terms & Conditions',
                'snippets' => ['1. Platform Role &amp; Acceptance', 'Mistri Da does not silently reassign', 'Pay on Service'],
            ],
            'cancellation-and-refund-policy' => [
                'heading' => 'Cancellation & Refund Policy',
                'snippets' => ['1. Customer Booking Cancellation', '60-minute response window', '5. Online Payment Refund Handling'],
            ],
        ];

        foreach ($cases as $slug => $expected) {
            $page = CmsPage::query()->where('slug', $slug)->firstOrFail();
            $this->assertSame('draft', $page->status);
            $this->assertNotEmpty($page->seo_title);
            $this->assertNotEmpty($page->meta_description);
            $this->assertStringNotContainsString('[Editable Placeholder', $page->content);

            // Draft gating: both /pages/{slug} and /{slug} must remain 404 until published
            $this->get('/pages/'.$slug)->assertNotFound();
            $this->get('/'.$slug)->assertNotFound();

            $cms->savePage([
                'title' => $page->title,
                'slug' => $page->slug,
                'content' => $page->content,
                'status' => 'published',
                'seo_title' => $page->seo_title,
                'meta_description' => $page->meta_description,
            ], $admin, $page);

            $this->get('/pages/'.$slug)
                ->assertStatus(301)
                ->assertRedirect(url('/'.$slug));

            $response = $this->get('/'.$slug)
                ->assertOk()
                ->assertSee($expected['heading'])
                ->assertSee('On This Page')
                ->assertSee('Table of Contents')
                ->assertSee('Back to Top')
                ->assertSee((string) $page->meta_description);

            foreach ($expected['snippets'] as $snippet) {
                $response->assertSee($snippet, false);
            }
        }

        // Footer contains Legal & Policies with canonical links and no /pages/ links
        $this->get('/')
            ->assertOk()
            ->assertSee('Legal &amp; Policies', false)
            ->assertSee('/privacy-policy')
            ->assertSee('/terms-and-conditions')
            ->assertSee('/cancellation-and-refund-policy')
            ->assertDontSee('/pages/privacy-policy')
            ->assertDontSee('/pages/terms-and-conditions')
            ->assertDontSee('/pages/cancellation-and-refund-policy');
    }

    public function test_clean_canonical_cms_urls_redirects_and_route_safety(): void
    {
        $cms = app(\App\Services\Admin\WebsiteCmsService::class);
        $cms->ensureInitialContent();

        $this->get('/about-us')->assertOk()->assertSee('About Us');
        $this->get('/faq')->assertOk()->assertSee('FAQ');
        $this->get('/how-it-works')->assertOk()->assertSee('How It Works');
        $this->get('/become-a-mistri')->assertOk()->assertSee('Become a Mistri');

        // Legacy /pages/{slug} redirects 301 to canonical /{slug} when published
        $this->get('/pages/about-us')->assertStatus(301)->assertRedirect(url('/about-us'));
        $this->get('/pages/faq')->assertStatus(301)->assertRedirect(url('/faq'));

        // Unknown CMS slugs return 404
        $this->get('/unknown-cms-slug-check')->assertNotFound();
        $this->get('/pages/unknown-cms-slug-check')->assertNotFound();

        // Reserved slugs cannot be created as CMS pages
        $admin = $this->makeUser('admin', '99998');
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $cms->savePage([
            'title' => 'Admin Override',
            'slug' => 'admin',
            'content' => '<p>Test</p>',
            'status' => 'published',
        ], $admin);
    }

    public function test_existing_routes_no_duplicate_names_and_canonical_navigation_links(): void
    {
        $cms = app(\App\Services\Admin\WebsiteCmsService::class);
        $cms->ensureInitialContent();

        $this->get('/')->assertOk();
        $this->get('/services')->assertOk();
        $this->get('/offers')->assertOk();
        $this->get('/contact')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/register')->assertOk();
        $this->get('/md-control-center/login')->assertOk();

        // Verify no duplicate route names
        $names = [];
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $name = $route->getName();
            if ($name !== null && $name !== '') {
                $this->assertArrayNotHasKey($name, $names, "Duplicate route name detected: {$name}");
                $names[$name] = true;
            }
        }

        $home = $this->get('/')->assertOk();
        $home->assertSee('href="'.url('/about-us').'"', false)
            ->assertSee('href="'.url('/faq').'"', false)
            ->assertSee('href="'.url('/become-a-mistri').'"', false)
            ->assertDontSee('/pages/about-us')
            ->assertDontSee('/pages/faq')
            ->assertDontSee('/pages/become-a-mistri')
            ->assertDontSee('/pages/how-it-works');
    }
}
