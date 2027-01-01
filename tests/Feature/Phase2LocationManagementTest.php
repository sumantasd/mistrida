<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Locations\Cities;
use App\Livewire\Admin\Locations\ServiceAreas;
use App\Models\ActivityLog;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Booking\BookingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase2LocationManagementTest extends TestCase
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
            'phone' => '+9194444'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_unauthorized_users_cannot_access_location_management_web_or_api(): void
    {
        $staff = $this->makeUser('staff', '00001');
        $customer = $this->makeUser('customer', '00002');

        $this->get('/admin/locations/cities')->assertRedirect('/md-control-center/login');
        $this->get('/admin/locations/service-areas')->assertRedirect('/md-control-center/login');

        foreach ([$staff, $customer] as $user) {
            $this->actingAs($user, 'web')->get('/admin/locations/cities')->assertForbidden();
            $this->actingAs($user, 'web')->get('/admin/locations/service-areas')->assertForbidden();
            Sanctum::actingAs($user, ['admin']);
            $this->getJson('/api/v1/admin/locations/cities')->assertForbidden();
            $this->postJson('/api/v1/admin/locations/cities', [])->assertForbidden();
        }
    }

    public function test_city_and_service_area_crud_duplicates_safe_deletion_and_booking_discovery(): void
    {
        $admin = $this->makeUser('admin', '00011');
        $this->actingAs($admin, 'web')->get('/admin/locations/cities')->assertOk();
        $this->actingAs($admin, 'web')->get('/admin/locations/service-areas')->assertOk();

        Sanctum::actingAs($admin, ['admin']);

        // Create City via API + duplicate check
        $cResp = $this->postJson('/api/v1/admin/locations/cities', [
            'name' => 'Kolkata',
            'district' => 'Kolkata',
            'state' => 'West Bengal',
        ])->assertStatus(201);
        $cityId = (int) $cResp->json('data.id');

        $this->postJson('/api/v1/admin/locations/cities', [
            'name' => 'kolkata',
            'state' => 'west bengal',
        ])->assertStatus(422);

        // Edit & toggle status via Livewire
        Livewire::actingAs($admin)
            ->test(Cities::class)
            ->call('openEdit', $cityId)
            ->set('district', 'South 24 Parganas')
            ->call('save')
            ->call('toggleStatus', $cityId)
            ->call('toggleStatus', $cityId);

        $this->assertDatabaseHas('cities', ['id' => $cityId, 'district' => 'South 24 Parganas', 'is_active' => true]);

        // Create Service Area + duplicate check
        $aResp = $this->postJson('/api/v1/admin/locations/service-areas', [
            'city_id' => $cityId,
            'name' => 'Salt Lake Sector V',
            'pincode' => '700091',
            'radius_km' => 8,
        ])->assertStatus(201);
        $areaId = (int) $aResp->json('data.id');

        $this->postJson('/api/v1/admin/locations/service-areas', [
            'city_id' => $cityId,
            'name' => 'salt lake sector v',
        ])->assertStatus(422);

        // Cannot delete City while ServiceArea exists
        $this->deleteJson("/api/v1/admin/locations/cities/{$cityId}")->assertStatus(422);

        // Assign Mistri to ServiceArea -> verify Mistri preservation, Safe Delete block, & BookingService discovery
        $mistriUser = $this->makeUser('mistri', '00012');
        $mistriProfile = MistriProfile::query()->create([
            'user_id' => $mistriUser->id,
            'provider_code' => 'MD-LOC1',
            'verification_status' => MistriVerificationStatus::Verified,
            'is_available' => true,
        ]);

        $cat = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::create(['category_id' => $cat->id, 'name' => 'Wiring', 'slug' => 'wiring', 'pricing_type' => 'fixed', 'base_price' => 400, 'is_active' => true]);
        $mistriProfile->categories()->attach($cat->id);
        $mistriProfile->serviceAreas()->attach($areaId, ['radius_km' => 8, 'is_primary' => true]);

        // Booking discovery finds Mistri in this centrally managed ServiceArea
        $eligible = app(BookingService::class)->listEligibleMistris($service->id, $areaId);
        $this->assertTrue($eligible->contains('id', $mistriUser->id));

        // ServiceArea Livewire shows assigned Mistri count & modal, and blocks deletion
        Livewire::actingAs($admin)
            ->test(ServiceAreas::class)
            ->assertSee('1 Mistris')
            ->call('viewMistris', $areaId)
            ->assertSee('MD-LOC1')
            ->call('confirmDelete', $areaId)
            ->call('deleteConfirmed')
            ->assertSee('Cannot delete this service area');

        // Unreferenced area & city CAN be deleted cleanly
        $tempCity = City::query()->create(['name' => 'Howrah', 'state' => 'West Bengal', 'slug' => 'howrah-wb', 'is_active' => true]);
        $tempArea = ServiceArea::query()->create(['city_id' => $tempCity->id, 'name' => 'Shibpur', 'radius_km' => 5, 'is_active' => true]);

        $this->deleteJson("/api/v1/admin/locations/service-areas/{$tempArea->id}")->assertOk();
        $this->deleteJson("/api/v1/admin/locations/cities/{$tempCity->id}")->assertOk();

        // Activity logs recorded
        $this->assertTrue(ActivityLog::query()->where('action', 'location.city_created')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'location.area_created')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'location.area_deleted')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'location.city_deleted')->exists());
    }
}
