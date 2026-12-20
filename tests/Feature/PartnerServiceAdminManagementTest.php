<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Kyc\Index as AdminKycIndex;
use App\Livewire\Admin\Mistris\Show as AdminMistriShow;
use App\Livewire\Partner\Services as PartnerServices;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriAvailability;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\PartnerChangeRequest;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\MistriManagementService;
use App\Services\Booking\AvailableMistriService;
use App\Services\Booking\BookingService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PartnerServiceAdminManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $partner;
    private User $customer;
    private MistriProfile $profile;
    private City $city;
    private ServiceArea $area;
    private ServiceCategory $category;
    private Service $acRepair;
    private Service $electrician;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');
        $adminRole = Role::findOrCreate('super_admin', 'web');
        Permission::findOrCreate('mistris.manage', 'web');
        Permission::findOrCreate('mistris.verify', 'web');
        $adminRole->givePermissionTo(['mistris.manage', 'mistris.verify']);

        $this->admin = User::factory()->create(['name' => 'Admin User', 'status' => UserStatus::Active]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create(['name' => 'Customer User', 'status' => UserStatus::Active]);
        $this->customer->assignRole('customer');

        $this->city = City::create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $this->area = ServiceArea::create(['city_id' => $this->city->id, 'name' => 'Ranaghat', 'slug' => 'ranaghat', 'is_active' => true]);
        $this->category = ServiceCategory::create(['name' => 'Home Repairs', 'slug' => 'home-repairs', 'is_active' => true, 'sort_order' => 1]);

        $this->acRepair = Service::create([
            'category_id' => $this->category->id,
            'name' => 'AC Repair',
            'slug' => 'ac-repair',
            'pricing_type' => 'fixed',
            'base_price' => 499,
            'is_active' => true,
        ]);

        $this->electrician = Service::create([
            'category_id' => $this->category->id,
            'name' => 'Electrician',
            'slug' => 'electrician',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ]);

        $this->partner = User::factory()->create(['name' => 'Jayanta Mistri', 'phone' => '+919800004001', 'status' => UserStatus::Active]);
        $this->partner->assignRole('mistri');

        $this->profile = MistriProfile::create([
            'user_id' => $this->partner->id,
            'provider_code' => 'MST-SVC001',
            'city_id' => $this->city->id,
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_verified' => true,
            'is_available' => true,
            'experience_years' => 5,
        ]);

        $this->profile->categories()->attach($this->category->id, ['is_active' => true]);
        $this->profile->serviceAreas()->attach($this->area->id, ['is_primary' => true]);

        MistriServicePrice::create([
            'mistri_profile_id' => $this->profile->id,
            'service_id' => $this->acRepair->id,
            'price' => 499,
            'pricing_type' => 'fixed',
            'is_active' => true,
            'status' => MistriServicePrice::STATUS_APPROVED,
        ]);

        MistriServicePrice::create([
            'mistri_profile_id' => $this->profile->id,
            'service_id' => $this->electrician->id,
            'price' => 299,
            'pricing_type' => 'fixed',
            'is_active' => true,
            'status' => MistriServicePrice::STATUS_APPROVED,
        ]);
    }

    public function test_service_ids_resolve_to_names_in_admin_and_partner_views_with_missing_fallback(): void
    {
        $req1 = PartnerChangeRequest::create([
            'mistri_profile_id' => $this->profile->id,
            'request_type' => 'service',
            'target_id' => $this->acRepair->id,
            'requested_payload' => ['service_id' => $this->acRepair->id],
            'status' => 'pending',
        ]);

        $reqMissing = PartnerChangeRequest::create([
            'mistri_profile_id' => $this->profile->id,
            'request_type' => 'price',
            'target_id' => 99999,
            'requested_payload' => ['price' => 350],
            'status' => 'pending',
        ]);

        $this->assertSame('AC Repair', $req1->targetDisplayName());
        $this->assertSame('Unavailable Service (#99999)', $reqMissing->targetDisplayName());

        $this->actingAs($this->admin);

        // Admin KYC application list shows multiple service names
        Livewire::test(AdminKycIndex::class)
            ->assertSee('AC Repair, Electrician');

        // Admin Mistri Show displays service names instead of raw IDs for pending change requests & manage services
        Livewire::test(AdminMistriShow::class, ['mistriId' => $this->partner->id])
            ->assertSee('Service Addition: AC Repair')
            ->assertDontSee("Service Addition (#{$this->acRepair->id})")
            ->assertSee('Price Change: Unavailable Service (#99999)')
            ->assertSee('Manage Partner Services')
            ->assertSee('Electrician');

        // Partner Services view also displays service name instead of raw #ID
        $this->actingAs($this->partner);
        Livewire::test(PartnerServices::class)
            ->assertSee('AC Repair')
            ->assertDontSee("#{$this->acRepair->id}");
    }

    public function test_admin_disable_enable_and_remove_service_blocks_new_bookings_while_preserving_existing_and_globals(): void
    {
        // Existing confirmed booking for AC Repair
        $existingBooking = Booking::create([
            'booking_number' => 'BK-EXIST-AC1',
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'city_id' => $this->city->id,
            'service_area_id' => $this->area->id,
            'service_id' => $this->acRepair->id,
            'status' => BookingStatus::Confirmed,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Station Road'],
            'problem_description' => 'Cooling issue',
            'service_name_snapshot' => 'AC Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 499,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 499,
            'request_expires_at' => now()->addHour(),
        ]);

        // Pending booking for AC Repair (to verify acceptBooking is blocked once disabled)
        $pendingBooking = Booking::create([
            'booking_number' => 'BK-PEND-AC2',
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->partner->id,
            'city_id' => $this->city->id,
            'service_area_id' => $this->area->id,
            'service_id' => $this->acRepair->id,
            'status' => BookingStatus::Pending,
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'scheduled_time' => '12:00',
            'address_snapshot' => ['address_line' => 'Station Road'],
            'problem_description' => 'Gas check',
            'service_name_snapshot' => 'AC Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 499,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 499,
            'request_expires_at' => now()->addHour(),
        ]);

        $this->actingAs($this->admin);

        // 1. Admin disables AC Repair for Partner
        Livewire::test(AdminMistriShow::class, ['mistriId' => $this->partner->id])
            ->set("serviceActionReasons.{$this->acRepair->id}", 'Temporarily paused by QA')
            ->call('disableService', $this->acRepair->id)
            ->assertSee('Partner service disabled')
            ->assertSee('Disabled');

        // Disabled service excluded from AvailableMistriService & new booking creation & acceptance
        $this->assertFalse(
            app(AvailableMistriService::class)->eligibleQuery($this->acRepair)->where('mistri_profiles.id', $this->profile->id)->exists()
        );
        // Electrician remains eligible!
        $this->assertTrue(
            app(AvailableMistriService::class)->eligibleQuery($this->electrician)->where('mistri_profiles.id', $this->profile->id)->exists()
        );

        try {
            app(BookingService::class)->acceptBooking($this->partner, $pendingBooking->id);
            $this->fail('Expected ValidationException when accepting a disabled service.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('service_id', $e->errors());
        }

        // Existing confirmed booking remains untouched
        $this->assertSame(BookingStatus::Confirmed, $existingBooking->fresh()->status);

        // Activity log recorded disable
        $this->assertTrue(ActivityLog::where('action', 'partner.service_disabled')->exists());

        // 2. Admin re-enables AC Repair
        Livewire::test(AdminMistriShow::class, ['mistriId' => $this->partner->id])
            ->set("serviceActionReasons.{$this->acRepair->id}", 'Re-enabled after training')
            ->call('enableService', $this->acRepair->id)
            ->assertSee('Partner service enabled');

        $this->assertTrue(
            app(AvailableMistriService::class)->eligibleQuery($this->acRepair)->where('mistri_profiles.id', $this->profile->id)->exists()
        );
        $this->assertTrue(ActivityLog::where('action', 'partner.service_enabled')->exists());

        // 3. Admin removes AC Repair association
        Livewire::test(AdminMistriShow::class, ['mistriId' => $this->partner->id])
            ->set("serviceActionReasons.{$this->acRepair->id}", 'No longer offering AC service')
            ->call('removeService', $this->acRepair->id)
            ->assertSee('Partner service association removed')
            ->assertSee('Removed');

        // Global service & category remain intact; existing booking remains intact; new bookings blocked
        $this->assertNotNull(Service::find($this->acRepair->id));
        $this->assertNotNull(ServiceCategory::find($this->category->id));
        $this->assertSame(BookingStatus::Confirmed, $existingBooking->fresh()->status);
        $this->assertFalse(
            app(AvailableMistriService::class)->eligibleQuery($this->acRepair)->where('mistri_profiles.id', $this->profile->id)->exists()
        );
        $this->assertTrue(ActivityLog::where('action', 'partner.service_removed')->exists());
    }

    public function test_unauthorized_users_cannot_manage_partner_services(): void
    {
        $mgmt = app(MistriManagementService::class);

        foreach ([$this->customer, $this->partner] as $unauthorized) {
            try {
                $mgmt->disablePartnerService($unauthorized, $this->partner->id, $this->acRepair->id, 'Unauthorized attempt');
                $this->fail('Expected AuthorizationException.');
            } catch (AuthorizationException $e) {
                $this->assertTrue(true);
            }
        }
    }
}
