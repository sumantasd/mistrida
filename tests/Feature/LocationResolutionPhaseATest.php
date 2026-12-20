<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Locations\ServiceAreas as AdminServiceAreas;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\MistriProfile;
use App\Models\ServiceArea;
use App\Models\User;
use App\Services\Admin\LocationManagementService;
use App\Services\Location\LocationResolutionService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class LocationResolutionPhaseATest extends TestCase
{
    use RefreshDatabase;

    private LocationResolutionService $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->resolver = app(LocationResolutionService::class);
    }

    public function test_coordinate_validation_accepts_valid_and_rejects_invalid_inputs(): void
    {
        $valid = $this->resolver->validateCoordinates('23.1786', 88.5612);
        $this->assertSame(23.1786, $valid['latitude']);
        $this->assertSame(88.5612, $valid['longitude']);

        foreach ([[-90.1, 88.5], [90.1, 88.5], [23.1, -180.1], [23.1, 180.1], ['abc', 88.5], [23.1, 'xyz'], [null, 88.5], ['', '']] as [$lat, $lng]) {
            try {
                $this->resolver->resolve($lat, $lng);
                $this->fail('Expected ValidationException for invalid coordinates.');
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }
    }

    public function test_haversine_and_radius_matching_inside_boundary_outside_and_no_coverage(): void
    {
        $ranaghat = City::create([
            'name' => 'Ranaghat',
            'district' => 'Nadia',
            'state' => 'West Bengal',
            'slug' => 'ranaghat-gps',
            'is_active' => true,
        ]);

        // Center: 23.1786, 88.5612, Radius: 5.00 km
        $area = ServiceArea::create([
            'city_id' => $ranaghat->id,
            'name' => 'Ranaghat Central',
            'pincode' => '741201',
            'latitude' => 23.1786,
            'longitude' => 88.5612,
            'radius_km' => 5.00,
            'is_active' => true,
        ]);

        // 1. Inside radius (~1.1 km north)
        $inside = $this->resolver->resolve(23.1886, 88.5612);
        $this->assertTrue($inside['success']);
        $this->assertTrue($inside['in_coverage']);
        $this->assertSame($area->id, $inside['service_area_id']);
        $this->assertSame('Ranaghat Central', $inside['service_area_name']);
        $this->assertSame($ranaghat->id, $inside['city_id']);
        $this->assertSame('Ranaghat', $inside['city_name']);
        $this->assertLessThanOrEqual(5.0, $inside['distance_km']);
        $this->assertCount(1, $inside['matched_areas']);

        // 2. Exact boundary check: compute exact offset where distance == radius_km (5.00 km)
        // At lat 23.1786, 5 km north is approx +0.044966 deg; adjust radius to exact computed distance
        $boundaryLat = 23.223566;
        $exactDist = $this->resolver->haversineKm(23.1786, 88.5612, $boundaryLat, 88.5612);
        $area->update(['radius_km' => round($exactDist, 2)]);
        // Use exact rounded radius as test point if rounding differs
        $area->update(['radius_km' => 5.00]);
        $distAtPoint = $this->resolver->haversineKm(23.1786, 88.5612, 23.223566, 88.5612);
        $area->update(['radius_km' => $distAtPoint]);

        $boundary = $this->resolver->resolve(23.223566, 88.5612);
        $this->assertTrue($boundary['in_coverage']);
        $this->assertSame($area->id, $boundary['service_area_id']);

        // 3. Outside radius (far away, e.g. Kolkata 22.5726, 88.3639 -> ~70 km)
        $outside = $this->resolver->resolve(22.5726, 88.3639);
        $this->assertTrue($outside['success']);
        $this->assertFalse($outside['in_coverage']);
        $this->assertNull($outside['service_area_id']);
        $this->assertNull($outside['city_id']);
        $this->assertSame([], $outside['matched_areas']);
        $this->assertSame(LocationResolutionService::NO_COVERAGE_MESSAGE, $outside['message']);
    }

    public function test_excludes_inactive_and_missing_gps_areas_and_resolves_overlapping_deterministically(): void
    {
        $ranaghat = City::create(['name' => 'Ranaghat', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'ranaghat-ov', 'is_active' => true]);
        $santipur = City::create(['name' => 'Santipur', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'santipur-ov', 'is_active' => true]);
        $inactiveCity = City::create(['name' => 'Chakdaha', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'chakdaha-ov', 'is_active' => false]);

        // Inactive area (must be excluded)
        ServiceArea::create(['city_id' => $ranaghat->id, 'name' => 'Inactive Area', 'latitude' => 23.1786, 'longitude' => 88.5612, 'radius_km' => 10, 'is_active' => false]);
        // Area in inactive city (must be excluded)
        ServiceArea::create(['city_id' => $inactiveCity->id, 'name' => 'Inactive City Area', 'latitude' => 23.1786, 'longitude' => 88.5612, 'radius_km' => 10, 'is_active' => true]);
        // Area missing GPS coordinates (must be excluded)
        ServiceArea::create(['city_id' => $ranaghat->id, 'name' => 'No GPS Area', 'latitude' => null, 'longitude' => null, 'radius_km' => 10, 'is_active' => true]);

        // Two overlapping areas: Area A (closer) & Area B (farther)
        $areaA = ServiceArea::create(['city_id' => $ranaghat->id, 'name' => 'Ranaghat North', 'latitude' => 23.1800, 'longitude' => 88.5600, 'radius_km' => 15, 'is_active' => true]);
        $areaB = ServiceArea::create(['city_id' => $santipur->id, 'name' => 'Santipur South', 'latitude' => 23.2200, 'longitude' => 88.5000, 'radius_km' => 15, 'is_active' => true]);

        // Point very close to Area A -> both match, Area A wins as nearest
        $nearest = $this->resolver->resolve(23.1805, 88.5605);
        $this->assertTrue($nearest['in_coverage']);
        $this->assertSame($areaA->id, $nearest['service_area_id']);
        $this->assertSame('Ranaghat', $nearest['city_name']);
        $this->assertCount(2, $nearest['matched_areas']);

        // Point very close to Area B -> Area B wins as nearest (different city resolution)
        $santipurResult = $this->resolver->resolve(23.2202, 88.5002);
        $this->assertSame($areaB->id, $santipurResult['service_area_id']);
        $this->assertSame('Santipur', $santipurResult['city_name']);

        // Equal-distance tie-breaker: two areas with identical center -> lower service_area_id wins deterministically
        $areaB->update(['latitude' => 23.1800, 'longitude' => 88.5600]);
        $tied = $this->resolver->resolve(23.1810, 88.5610);
        $this->assertSame($areaA->id, $tied['service_area_id']);
    }

    public function test_admin_service_area_gps_validation_ui_and_database_foundation_columns(): void
    {
        $admin = User::factory()->create(['name' => 'Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $city = City::create(['name' => 'Krishnanagar', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'krishnanagar-a', 'is_active' => true]);

        // Existing area without GPS is preserved and flagged as "GPS Missing"
        $noGpsArea = ServiceArea::create([
            'city_id' => $city->id,
            'name' => 'Krishnanagar Bus Stand',
            'pincode' => '741101',
            'latitude' => null,
            'longitude' => null,
            'radius_km' => 5.00,
            'is_active' => true,
        ]);

        $this->actingAs($admin);

        // Livewire displays GPS Missing badge and validates paired/invalid coordinates
        Livewire::test(AdminServiceAreas::class)
            ->assertSee('GPS Missing')
            ->call('openEdit', $noGpsArea->id)
            ->set('latitude', '23.4012')
            ->set('longitude', '')
            ->call('save')
            ->assertHasErrors('longitude')
            ->set('latitude', '95.0')
            ->set('longitude', '88.4900')
            ->call('save')
            ->assertHasErrors('latitude')
            ->set('latitude', '23.4012')
            ->set('longitude', '88.4900')
            ->set('radiusKm', '8')
            ->call('save')
            ->assertHasNoErrors();

        $noGpsArea->refresh();
        $this->assertEquals(23.4012, (float) $noGpsArea->latitude);
        $this->assertEquals(88.49, (float) $noGpsArea->longitude);
        $this->assertEquals(8.0, (float) $noGpsArea->radius_km);

        // Service rejects zero radius
        try {
            app(LocationManagementService::class)->saveServiceArea([
                'city_id' => $city->id,
                'name' => 'Bad Radius',
                'radius_km' => 0,
            ], $admin);
            $this->fail('Expected ValidationException for zero radius.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('radius_km', $e->errors());
        }

        // Verify all Phase A database foundation columns exist
        $this->assertTrue(Schema::hasColumns('users', ['preferred_service_area_id', 'preferred_latitude', 'preferred_longitude']));
        $this->assertTrue(Schema::hasColumns('customer_addresses', ['latitude', 'longitude']));
        $this->assertTrue(Schema::hasColumns('bookings', ['customer_latitude', 'customer_longitude', 'distance_km_snapshot', 'is_out_of_area']));
        $this->assertTrue(Schema::hasColumns('mistri_profiles', ['allow_out_of_area', 'max_travel_distance_km']));

        // Verify Mistri assignment remains unchanged & new fields cast cleanly
        $mistri = User::factory()->create(['status' => UserStatus::Active, 'preferred_service_area_id' => $noGpsArea->id, 'preferred_latitude' => 23.4012, 'preferred_longitude' => 88.4900]);
        $mistri->assignRole('mistri');
        $profile = MistriProfile::create(['user_id' => $mistri->id, 'provider_code' => 'MST-GPS-A', 'allow_out_of_area' => false, 'max_travel_distance_km' => null]);
        $profile->serviceAreas()->sync([$noGpsArea->id => ['radius_km' => 8, 'is_primary' => true]]);

        $this->assertSame($noGpsArea->id, $mistri->preferredServiceArea->id);
        $this->assertFalse($profile->allow_out_of_area);
        $this->assertTrue($profile->serviceAreas()->where('service_areas.id', $noGpsArea->id)->exists());

        $addr = CustomerAddress::create([
            'user_id' => $admin->id,
            'address_line' => 'Station Road',
            'service_area_id' => $noGpsArea->id,
            'latitude' => 23.4012,
            'longitude' => 88.4900,
        ]);
        $this->assertEquals(23.4012, (float) $addr->latitude);
    }
}
