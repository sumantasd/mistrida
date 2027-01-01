<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Services\Addons as AddonsComponent;
use App\Livewire\Admin\Services\Categories as CategoriesComponent;
use App\Livewire\Admin\Services\Faqs as FaqsComponent;
use App\Livewire\Admin\Services\Index as ServicesIndex;
use App\Livewire\Admin\Services\Pricing as PricingComponent;
use App\Livewire\Admin\Services\Subcategories as SubcategoriesComponent;
use App\Models\Service;
use App\Models\ServiceAddon;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\ServiceCatalogService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase26ServicesManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_unauthorized_users_cannot_access_services_admin_routes(): void
    {
        foreach (['categories', 'subcategories', '', 'pricing', 'addons', 'faqs'] as $path) {
            $url = $path === '' ? '/admin/services' : "/admin/services/{$path}";
            $this->get($url)->assertRedirect('/md-control-center/login');
        }

        $staff = $this->createAdmin('staff', 'staff.srv@example.test');
        $this->actingAs($staff, 'web')->get('/admin/services')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/services/categories')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/services/pricing')->assertForbidden();

        $customer = User::create(['name' => 'Cust', 'phone' => '+919800099001', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');
        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/admin/services')->assertForbidden();
        $this->postJson('/api/v1/admin/services/categories', ['name' => 'Hack'])->assertForbidden();
    }

    public function test_categories_subcategories_circular_guard_and_safe_deletion(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin('admin', 'cat.admin@example.test');

        Livewire::actingAs($admin)
            ->test(CategoriesComponent::class)
            ->call('openCreate')
            ->set('name', 'AC & Appliance')
            ->set('sort_order', 1)
            ->set('image', UploadedFile::fake()->image('ac.png', 200, 200))
            ->call('save')
            ->assertHasNoErrors();

        $cat = ServiceCategory::query()->where('slug', 'ac-appliance')->firstOrFail();
        Storage::disk('public')->assertExists($cat->icon_path);

        Livewire::actingAs($admin)
            ->test(SubcategoriesComponent::class)
            ->call('openCreate')
            ->set('parent_id', (string) $cat->id)
            ->set('name', 'Split AC Repair')
            ->call('save')
            ->assertHasNoErrors();

        $sub = ServiceCategory::query()->where('slug', 'split-ac-repair')->firstOrFail();
        $this->assertSame($cat->id, $sub->parent_id);

        // Circular parent-child guard
        $catalog = app(ServiceCatalogService::class);
        try {
            $catalog->saveCategory($admin, $cat->id, ['name' => $cat->name, 'parent_id' => $sub->id]);
            $this->fail('Expected ValidationException for circular parent.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('parent_id', $e->errors());
        }

        // Cannot delete parent category while subcategory exists
        try {
            $catalog->deleteCategory($admin, $cat->id);
            $this->fail('Expected ValidationException when deleting category with subcategory.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('category', $e->errors());
        }
    }

    public function test_services_pricing_addons_faqs_and_public_catalog_isolation(): void
    {
        Storage::fake('public');
        $admin = $this->createAdmin('admin', 'srv.admin@example.test');

        $activeCat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $inactiveCat = ServiceCategory::create(['name' => 'Archived', 'slug' => 'archived', 'is_active' => false]);
        $subCat = ServiceCategory::create(['parent_id' => $activeCat->id, 'name' => 'Tap & Pipe', 'slug' => 'tap-pipe', 'is_active' => true]);

        // Inactive category rejected for new service
        $catalog = app(ServiceCatalogService::class);
        try {
            $catalog->saveService($admin, null, [
                'category_id' => $inactiveCat->id,
                'name' => 'Blocked Service',
                'pricing_type' => 'fixed',
                'base_price' => 100,
            ]);
            $this->fail('Expected ValidationException for inactive category.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('category_id', $e->errors());
        }

        // Create active service & inactive service
        Livewire::actingAs($admin)
            ->test(ServicesIndex::class)
            ->call('openCreate')
            ->set('category_id', (string) $activeCat->id)
            ->set('subcategory_id', (string) $subCat->id)
            ->set('name', 'Tap Leakage Fix')
            ->set('base_price', '299.00')
            ->set('inspection_fee', '99.00')
            ->set('is_featured', true)
            ->set('is_active', true)
            ->set('image', UploadedFile::fake()->image('tap.jpg', 300, 200))
            ->call('save')
            ->assertHasNoErrors();

        $srv = Service::query()->where('slug', 'tap-leakage-fix')->firstOrFail();
        $inactiveSrv = $catalog->saveService($admin, null, [
            'category_id' => $activeCat->id,
            'name' => 'Hidden Draft Service',
            'pricing_type' => 'fixed',
            'base_price' => 199,
            'is_active' => false,
        ]);

        // Pricing update + min/max validation + history
        Livewire::actingAs($admin)
            ->test(PricingComponent::class)
            ->call('openEdit', $srv->id)
            ->set('pricing_type', 'range')
            ->set('base_price', '349.00')
            ->set('min_price', '500.00')
            ->set('max_price', '300.00')
            ->call('savePricing')
            ->assertHasErrors(['max_price']);

        Livewire::actingAs($admin)
            ->test(PricingComponent::class)
            ->call('openEdit', $srv->id)
            ->set('pricing_type', 'range')
            ->set('base_price', '349.00')
            ->set('min_price', '299.00')
            ->set('max_price', '599.00')
            ->set('inspection_fee', '99.00')
            ->set('notes', 'Seasonal rate adjustment')
            ->call('savePricing')
            ->assertHasNoErrors();

        $this->assertSame(2, $srv->pricingHistories()->count());

        // Add-on create + assign (duplicate-safe)
        Livewire::actingAs($admin)
            ->test(AddonsComponent::class)
            ->set('name', 'Spare Washer Kit')
            ->set('price', '75.00')
            ->call('saveAddon')
            ->assertHasNoErrors();

        $addon = ServiceAddon::query()->where('slug', 'spare-washer-kit')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(AddonsComponent::class)
            ->set('assignServiceId', (string) $srv->id)
            ->set('selectedAddonIds', [$addon->id, $addon->id])
            ->call('assignToService')
            ->assertHasNoErrors();

        $this->assertSame(1, $srv->addons()->count());

        // FAQ create
        Livewire::actingAs($admin)
            ->test(FaqsComponent::class)
            ->set('service_id', (string) $srv->id)
            ->set('question', 'Is spare part cost included?')
            ->set('answer', 'Basic washers are available as an add-on.')
            ->call('saveFaq')
            ->assertHasNoErrors();

        // Service Show page
        $this->actingAs($admin, 'web')
            ->get("/admin/services/{$srv->id}")
            ->assertOk()
            ->assertSee('Tap Leakage Fix')
            ->assertSee('Spare Washer Kit');

        // Public catalog API returns ONLY active records
        $this->getJson('/api/v1/services/categories')
            ->assertOk()
            ->assertSee('Plumbing')
            ->assertDontSee('Archived');

        $this->getJson('/api/v1/services')
            ->assertOk()
            ->assertSee('Tap Leakage Fix')
            ->assertDontSee('Hidden Draft Service');

        $this->getJson("/api/v1/services/{$srv->slug}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Tap Leakage Fix');

        // Admin API
        Sanctum::actingAs($admin, ['*']);
        $this->getJson('/api/v1/admin/services')->assertOk();
        $this->patchJson("/api/v1/admin/services/{$srv->id}/pricing", [
            'pricing_type' => 'fixed',
            'base_price' => 399,
            'inspection_fee' => 99,
        ])->assertOk();
    }

    private function createAdmin(string $role, string $email): User
    {
        $user = User::create([
            'name' => ucfirst($role).' Admin',
            'email' => $email,
            'email_verified_at' => now(),
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }
}
