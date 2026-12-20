<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Services\Categories as AdminCategories;
use App\Livewire\Admin\Services\Index as AdminServices;
use App\Livewire\Admin\Services\Subcategories as AdminSubcategories;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\OfficialServiceCatalogueSeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceImageAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(OfficialServiceCatalogueSeeder::class);
    }

    protected function adminUser(): User
    {
        $user = User::factory()->create([
            'phone' => '+919555512345',
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    public function test_admin_can_upload_replace_and_remove_category_subcategory_and_service_images(): void
    {
        Storage::fake('public');
        $this->actingAs($this->adminUser());

        $cat = ServiceCategory::query()->whereNull('parent_id')->firstOrFail();
        $sub = ServiceCategory::query()->where('parent_id', $cat->id)->firstOrFail();
        $srv = Service::query()->where('category_id', $cat->id)->firstOrFail();

        // Category upload & remove
        Livewire::test(AdminCategories::class)
            ->call('openEdit', $cat->id)
            ->set('image', UploadedFile::fake()->image('cat-new.webp', 800, 600))
            ->call('save')
            ->assertHasNoErrors();

        $cat->refresh();
        $this->assertNotNull($cat->icon_path);
        Storage::disk('public')->assertExists($cat->icon_path);

        Livewire::test(AdminCategories::class)
            ->call('openEdit', $cat->id)
            ->call('removeExistingImage')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($cat->fresh()->icon_path);

        // Subcategory upload & remove
        Livewire::test(AdminSubcategories::class)
            ->call('openEdit', $sub->id)
            ->set('image', UploadedFile::fake()->image('sub-new.png', 800, 600))
            ->call('save')
            ->assertHasNoErrors();

        $sub->refresh();
        $this->assertNotNull($sub->icon_path);
        Storage::disk('public')->assertExists($sub->icon_path);

        Livewire::test(AdminSubcategories::class)
            ->call('openEdit', $sub->id)
            ->call('removeExistingImage')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($sub->fresh()->icon_path);

        // Service upload & remove
        Livewire::test(AdminServices::class)
            ->call('openEdit', $srv->id)
            ->set('image', UploadedFile::fake()->image('srv-new.jpg', 800, 600))
            ->call('save')
            ->assertHasNoErrors();

        $srv->refresh();
        $this->assertNotNull($srv->image_path);
        Storage::disk('public')->assertExists($srv->image_path);

        Livewire::test(AdminServices::class)
            ->call('openEdit', $srv->id)
            ->call('removeExistingImage')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($srv->fresh()->image_path);
    }

    public function test_public_services_and_category_pages_render_images(): void
    {
        $this->seed(\Database\Seeders\DemoMistriSeeder::class);

        $this->withSession(['website_location' => ['source' => 'manual', 'city' => 'Kolkata', 'city_name' => 'Kolkata', 'label' => 'Kolkata', 'in_coverage' => true]])
            ->get('/services')
            ->assertOk()
            ->assertSee('Explore All Service')
            ->assertSee('images/website/categories/refrigerator-service.webp', false);

        $this->get('/services/refrigerator-service')
            ->assertOk()
            ->assertSee('Refrigerator Service')
            ->assertSee('images/website/categories/refrigerator-service.webp', false);
    }
}
