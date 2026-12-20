<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Kyc\Show as AdminKycShow;
use App\Livewire\Admin\Mistris\Index as AdminMistrisIndex;
use App\Livewire\Admin\Mistris\Show as AdminMistrisShow;
use App\Livewire\Partner\Areas as PartnerAreas;
use App\Livewire\Partner\Pricing as PartnerPricing;
use App\Livewire\Partner\Profile as PartnerProfile;
use App\Livewire\Partner\Services as PartnerServices;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriAvailability;
use App\Models\MistriDocument;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\MistriUnavailableDate;
use App\Models\PartnerChangeRequest;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Admin\MistriManagementService;
use App\Services\Admin\PartnerChangeRequestService;
use App\Services\Booking\AvailableMistriService;
use App\Services\Booking\BookingService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerApprovalControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function seedApprovedPartner(): array
    {
        $admin = User::factory()->create(['name' => 'Super Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $customer = User::factory()->create(['name' => 'Test Customer', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $partner = User::factory()->create([
            'name' => 'Jayanta Das',
            'phone' => '+919876501111',
            'email' => 'jayanta@example.com',
            'status' => UserStatus::Active,
        ]);
        $partner->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $partner->id,
            'provider_code' => 'MST-CTRL-1',
            'gender' => 'male',
            'dob' => '1995-03-14',
            'experience_years' => 6,
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'verified_by' => $admin->id,
            'verified_at' => now(),
            'is_available' => true,
        ]);

        $cat1 = ServiceCategory::create(['name' => 'Electrical', 'slug' => 'electrical-ctrl', 'is_active' => true, 'sort_order' => 1]);
        $cat2 = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing-ctrl', 'is_active' => true, 'sort_order' => 2]);
        $sub1 = ServiceCategory::create(['parent_id' => $cat1->id, 'name' => 'Fans', 'slug' => 'fans-ctrl', 'is_active' => true, 'sort_order' => 1]);

        $srv1 = Service::create([
            'category_id' => $cat1->id,
            'subcategory_id' => $sub1->id,
            'name' => 'Fan Installation',
            'slug' => 'fan-inst-ctrl',
            'pricing_type' => 'fixed',
            'base_price' => 300,
            'is_active' => true,
        ]);
        $srv2 = Service::create([
            'category_id' => $cat1->id,
            'subcategory_id' => $sub1->id,
            'name' => 'Fan Repair',
            'slug' => 'fan-rep-ctrl',
            'pricing_type' => 'fixed',
            'base_price' => 250,
            'is_active' => true,
        ]);

        $skill1 = Skill::create(['service_category_id' => $cat1->id, 'name' => 'Fans', 'slug' => 'fans-ctrl', 'is_active' => true]);
        $skill2 = Skill::create(['service_category_id' => $cat1->id, 'name' => 'Inverter Wiring', 'slug' => 'inv-ctrl', 'is_active' => true]);

        $city = City::create(['name' => 'Ranaghat', 'district' => 'Nadia', 'state' => 'West Bengal', 'slug' => 'ranaghat-ctrl', 'is_active' => true]);
        $area1 = ServiceArea::create(['city_id' => $city->id, 'name' => 'Ranaghat Station', 'pincode' => '741201', 'is_active' => true]);
        $area2 = ServiceArea::create(['city_id' => $city->id, 'name' => 'Anulia', 'pincode' => '741202', 'is_active' => true]);

        $profile->categories()->sync([$cat1->id => ['is_active' => true]]);
        $profile->skills()->sync([$skill1->id => ['proficiency_level' => 'expert', 'is_verified_claim' => true, 'verification_status' => 'verified']]);
        $profile->serviceAreas()->sync([$area1->id => ['radius_km' => 10, 'is_primary' => true]]);

        $priceRow = MistriServicePrice::create([
            'mistri_profile_id' => $profile->id,
            'service_id' => $srv1->id,
            'price' => 350,
            'pricing_type' => 'fixed',
            'is_active' => true,
        ]);

        for ($d = 0; $d <= 6; $d++) {
            MistriAvailability::create([
                'mistri_profile_id' => $profile->id,
                'day_of_week' => $d,
                'start_time' => '09:00',
                'end_time' => '18:00',
                'is_active' => true,
            ]);
        }

        return compact('admin', 'customer', 'partner', 'profile', 'cat1', 'cat2', 'srv1', 'srv2', 'skill1', 'skill2', 'city', 'area1', 'area2', 'priceRow');
    }

    public function test_approved_partner_service_skill_and_price_changes_require_admin_approval_and_preserve_booking_snapshots(): void
    {
        Notification::fake();
        $data = $this->seedApprovedPartner();

        // Create an existing booking with snapshot price 350
        $booking = Booking::create([
            'booking_number' => 'BK-CTRL-1',
            'customer_id' => $data['customer']->id,
            'mistri_id' => $data['partner']->id,
            'service_id' => $data['srv1']->id,
            'service_area_id' => $data['area1']->id,
            'status' => BookingStatus::Accepted,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Ranaghat Station'],
            'problem_description' => 'Install ceiling fan',
            'service_name_snapshot' => 'Fan Installation',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 350,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 350,
            'request_expires_at' => now()->addHours(2),
        ]);

        // 1. Partner submits new service + skill -> stays pending, NOT active immediately
        $this->actingAs($data['partner']);
        Livewire::test(PartnerServices::class)
            ->set('selectedCategoryIds', [$data['cat1']->id, $data['cat2']->id])
            ->set('selectedSkillIds', [$data['skill1']->id, $data['skill2']->id])
            ->set('selectedServiceIds', [$data['srv1']->id, $data['srv2']->id])
            ->call('save')
            ->assertSee('Pending Approval');

        $this->assertFalse(MistriServicePrice::where('mistri_profile_id', $data['profile']->id)->where('service_id', $data['srv2']->id)->exists());
        $this->assertDatabaseHas('partner_change_requests', ['mistri_profile_id' => $data['profile']->id, 'request_type' => 'service', 'target_id' => $data['srv2']->id, 'status' => 'pending']);

        // 2. Partner submits price change for srv1 (350 -> 500) -> existing 350 remains active
        Livewire::test(PartnerPricing::class)
            ->set("prices.{$data['srv1']->id}", '500')
            ->set("pricingTypes.{$data['srv1']->id}", 'fixed')
            ->call('saveServicePrice', $data['srv1']->id)
            ->assertSee('Pending Approval');

        $this->assertEquals(350.0, (float) $data['priceRow']->fresh()->price);

        // 3. Admin rejects srv2 service request with reason; approves price change
        $svcReq = PartnerChangeRequest::where('request_type', 'service')->where('target_id', $data['srv2']->id)->firstOrFail();
        $priceReq = PartnerChangeRequest::where('request_type', 'price')->where('target_id', $data['srv1']->id)->firstOrFail();

        $changeService = app(PartnerChangeRequestService::class);
        $changeService->rejectRequest($data['admin'], $svcReq->id, 'No certification provided');
        $this->assertFalse(MistriServicePrice::where('mistri_profile_id', $data['profile']->id)->where('service_id', $data['srv2']->id)->exists());

        $changeService->approveRequest($data['admin'], $priceReq->id);
        $this->assertEquals(500.0, (float) $data['priceRow']->fresh()->price);

        // Existing booking price snapshot remains 350
        $this->assertEquals(350.0, (float) $booking->fresh()->service_base_price_snapshot);
        $this->assertEquals(350.0, (float) $booking->fresh()->estimated_total_snapshot);
    }

    public function test_partner_cannot_add_arbitrary_pincodes_or_remove_areas_without_admin_approval(): void
    {
        Notification::fake();
        $data = $this->seedApprovedPartner();

        $this->actingAs($data['partner']);

        Livewire::test(PartnerAreas::class)
            ->set('newPincode', '700001')
            ->call('addPincode')
            ->assertHasErrors('newPincode');

        // Request adding area2 and removing area1 -> existing area1 stays attached until Admin approves
        Livewire::test(PartnerAreas::class)
            ->set('selectedAreaIds', [$data['area2']->id])
            ->call('save')
            ->assertSee('Pending Approval');

        $this->assertTrue($data['profile']->serviceAreas()->where('service_areas.id', $data['area1']->id)->exists());
        $this->assertFalse($data['profile']->serviceAreas()->where('service_areas.id', $data['area2']->id)->exists());

        $addReq = PartnerChangeRequest::where('request_type', 'area_add')->where('target_id', $data['area2']->id)->firstOrFail();
        app(PartnerChangeRequestService::class)->approveRequest($data['admin'], $addReq->id);

        $this->assertTrue($data['profile']->serviceAreas()->where('service_areas.id', $data['area2']->id)->exists());
    }

    public function test_customer_visibility_outside_hours_paused_partner_and_slot_validation(): void
    {
        $data = $this->seedApprovedPartner();

        // Pause partner -> still visible in Customer discovery, but slots are blocked and booking is rejected
        $data['profile']->update(['is_available' => false]);
        $discovery = app(AvailableMistriService::class);
        $found = $discovery->eligibleQuery($data['srv1'], serviceAreaId: $data['area1']->id)->get();
        $this->assertTrue($found->contains('id', $data['profile']->id));

        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString();
        $pausedSlots = $discovery->availableSlotsForDate($data['profile']->fresh(), $tomorrow);
        $this->assertFalse($pausedSlots['available']);
        $this->assertSame([], $pausedSlots['slots']);

        // Unpause -> outside working hours (21:00) has no bookable slot, past slots blocked, leave dates blocked
        $data['profile']->update(['is_available' => true]);
        $bookingService = app(BookingService::class);

        try {
            $bookingService->createBooking($data['customer'], [
                'service_id' => $data['srv1']->id,
                'mistri_id' => $data['partner']->id,
                'service_area_id' => $data['area1']->id,
                'scheduled_date' => $tomorrow,
                'scheduled_time' => '21:00',
                'address_line' => 'Ranaghat Station Road',
                'problem_description' => 'Outside hours test',
                'payment_method' => 'cash_on_service',
            ]);
            $this->fail('Booking outside working hours should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scheduled_time', $e->errors());
        }

        // Past date check
        $yesterday = CarbonImmutable::now('Asia/Kolkata')->subDay()->toDateString();
        try {
            $bookingService->createBooking($data['customer'], [
                'service_id' => $data['srv1']->id,
                'mistri_id' => $data['partner']->id,
                'service_area_id' => $data['area1']->id,
                'scheduled_date' => $yesterday,
                'scheduled_time' => '10:00',
                'address_line' => 'Ranaghat Station Road',
                'problem_description' => 'Past date test',
                'payment_method' => 'cash_on_service',
            ]);
            $this->fail('Past slot booking should fail.');
        } catch (ValidationException $e) {
            $this->assertTrue(array_key_exists('scheduled_date', $e->errors()) || array_key_exists('scheduled_time', $e->errors()));
        }

        // Leave date blocks booking
        MistriUnavailableDate::create([
            'mistri_profile_id' => $data['profile']->id,
            'start_date' => $tomorrow,
            'end_date' => $tomorrow,
            'reason' => 'Personal leave',
        ]);

        $leaveSlots = $discovery->availableSlotsForDate($data['profile']->fresh(), $tomorrow);
        $this->assertFalse($leaveSlots['available']);

        try {
            $bookingService->createBooking($data['customer'], [
                'service_id' => $data['srv1']->id,
                'mistri_id' => $data['partner']->id,
                'service_area_id' => $data['area1']->id,
                'scheduled_date' => $tomorrow,
                'scheduled_time' => '10:00',
                'address_line' => 'Ranaghat Station Road',
                'problem_description' => 'Leave date test',
                'payment_method' => 'cash_on_service',
            ]);
            $this->fail('Leave date booking should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('scheduled_date', $e->errors());
        }
    }

    public function test_admin_mistris_area_display_kyc_button_visibility_skills_safe_delete_dob_and_rbac(): void
    {
        $data = $this->seedApprovedPartner();

        // 1. Admin Mistris Index displays actual Ranaghat area (not empty/Kolkata)
        $this->actingAs($data['admin']);
        Livewire::test(AdminMistrisIndex::class)
            ->assertSee('Ranaghat Station')
            ->assertSee('Ranaghat')
            ->assertSee('741201');

        // 2. Approved KYC page hides Approve Partner Application & Reject KYC buttons
        Livewire::test(AdminKycShow::class, ['profileId' => $data['profile']->id])
            ->assertSee('Approved')
            ->assertDontSee('Approve Partner Application')
            ->assertDontSee('Reject KYC');

        // 3. Skill verification: add pending skill, verify & reject cleanly without "Unverified Claim"
        $data['profile']->skills()->attach($data['skill2']->id, ['proficiency_level' => 'intermediate', 'is_verified_claim' => false, 'verification_status' => 'pending']);
        Livewire::test(AdminMistrisShow::class, ['mistriId' => $data['partner']->id])
            ->assertSee('Pending Verification')
            ->assertDontSee('Unverified Claim')
            ->call('verifySkill', $data['skill2']->id)
            ->assertSee('Skill claim verified.');

        // 4. DOB formats DD/MM/YYYY <-> YYYY-MM-DD
        $this->actingAs($data['partner']);
        Livewire::test(PartnerProfile::class)
            ->assertSet('dob', '14/03/1995')
            ->set('dob', '27/01/1998')
            ->call('save');
        $this->assertSame('1998-01-27', $data['profile']->fresh()->dob?->toDateString());

        // 5. Customer cannot invoke Admin MistriManagementService
        try {
            app(MistriManagementService::class)->safeDeleteOrArchiveMistri($data['customer'], $data['partner']->id, 'Unauthorized');
            $this->fail('Customer should be blocked.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // 6. Safe Delete: demo account with 0 history is permanently deleted; account with booking is archived
        $demoUser = User::factory()->create(['name' => 'Demo Mistri', 'phone' => '+919876509999', 'status' => UserStatus::Active]);
        $demoUser->assignRole('mistri');
        MistriProfile::create(['user_id' => $demoUser->id, 'provider_code' => 'MST-DEMO', 'verification_status' => MistriVerificationStatus::Pending, 'application_status' => PartnerApplicationStatus::Draft]);

        $this->actingAs($data['admin']);
        $resDemo = app(MistriManagementService::class)->safeDeleteOrArchiveMistri($data['admin'], $demoUser->id, 'Demo cleanup');
        $this->assertSame('deleted', $resDemo);
        $this->assertNull(User::withTrashed()->find($demoUser->id));

        // Create booking for Jayanta Das -> safeDeleteOrArchiveMistri archives instead of deleting
        Booking::create([
            'booking_number' => 'BK-KEEP-1',
            'customer_id' => $data['customer']->id,
            'mistri_id' => $data['partner']->id,
            'service_id' => $data['srv1']->id,
            'service_area_id' => $data['area1']->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Ranaghat'],
            'problem_description' => 'Done',
            'service_name_snapshot' => 'Fan Installation',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 350,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 350,
            'request_expires_at' => now()->addHours(2),
        ]);

        $resReal = app(MistriManagementService::class)->safeDeleteOrArchiveMistri($data['admin'], $data['partner']->id, 'Account closure');
        $this->assertSame('archived', $resReal);
        $this->assertNotNull(User::withTrashed()->find($data['partner']->id));
        $this->assertDatabaseHas('bookings', ['booking_number' => 'BK-KEEP-1']);
    }

    public function test_admin_mistris_livewire_delete_dependency_counts_archive_and_missing_table_handling(): void
    {
        $data = $this->seedApprovedPartner();
        $this->actingAs($data['admin']);

        // 1. Clean demo Mistri via Livewire Admin\Mistris\Index
        $demoUser = User::factory()->create(['name' => 'Demo Clean Mistri', 'phone' => '+919876508888', 'status' => UserStatus::Active]);
        $demoUser->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $demoUser->id,
            'provider_code' => 'MST-DEMO-LW',
            'verification_status' => MistriVerificationStatus::Pending,
            'application_status' => PartnerApplicationStatus::Draft,
        ]);

        Livewire::test(AdminMistrisIndex::class)
            ->call('confirmDeleteMistri', $demoUser->id)
            ->assertSet('showDeleteConfirmModal', true)
            ->assertSet('deleteDependencies.has_history', false)
            ->assertSet('deleteDependencies.bookings', 0)
            ->assertSet('deleteDependencies.earnings', 0)
            ->assertSet('deleteDependencies.payouts', 0)
            ->assertSet('deleteDependencies.payments', 0)
            ->assertSet('deleteDependencies.documents', 0)
            ->set('deleteReason', 'Demo cleanup')
            ->call('executeDeleteMistri')
            ->assertSee('permanently deleted');

        $this->assertNull(User::withTrashed()->find($demoUser->id));
        $this->assertTrue(ActivityLog::where('action', 'mistri.deleted')->exists());

        // 2. Mistri with full financial, booking, and KYC history via Livewire
        $booking = Booking::create([
            'booking_number' => 'BK-FIN-1',
            'customer_id' => $data['customer']->id,
            'mistri_id' => $data['partner']->id,
            'service_id' => $data['srv1']->id,
            'service_area_id' => $data['area1']->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Ranaghat'],
            'problem_description' => 'Completed work',
            'service_name_snapshot' => 'Fan Installation',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 350,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 350,
            'request_expires_at' => now()->addHours(2),
        ]);

        $payment = Payment::create([
            'payment_number' => 'PAY-FIN-1',
            'booking_id' => $booking->id,
            'customer_id' => $data['customer']->id,
            'payment_method' => 'cash_on_service',
            'amount' => 350,
            'currency' => 'INR',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $payout = MistriPayout::create([
            'payout_number' => 'PO-FIN-1',
            'mistri_id' => $data['partner']->id,
            'amount' => 315,
            'status' => 'processed',
        ]);

        MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $payment->id,
            'mistri_id' => $data['partner']->id,
            'gross_amount' => 350,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10,
            'commission_amount' => 35,
            'net_amount' => 315,
            'status' => 'paid',
            'payout_id' => $payout->id,
            'calculated_at' => now(),
        ]);

        MistriDocument::create([
            'mistri_profile_id' => $data['profile']->id,
            'document_type' => 'aadhaar',
            'disk' => 'local',
            'file_path' => 'kyc/test/aadhaar.jpg',
            'original_name' => 'aadhaar.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => 'verified',
        ]);

        Livewire::test(AdminMistrisIndex::class)
            ->call('confirmDeleteMistri', $data['partner']->id)
            ->assertSet('showDeleteConfirmModal', true)
            ->assertSet('deleteDependencies.has_history', true)
            ->assertSet('deleteDependencies.bookings', 1)
            ->assertSet('deleteDependencies.earnings', 1)
            ->assertSet('deleteDependencies.payouts', 1)
            ->assertSet('deleteDependencies.payments', 1)
            ->assertSet('deleteDependencies.documents', 1)
            ->set('deleteReason', 'Account archived')
            ->call('executeDeleteMistri')
            ->assertSee('archived safely');

        $this->assertNotNull(User::withTrashed()->find($data['partner']->id));
        $this->assertDatabaseHas('mistri_earnings', ['mistri_id' => $data['partner']->id]);
        $this->assertDatabaseHas('mistri_payouts', ['mistri_id' => $data['partner']->id]);
        $this->assertDatabaseHas('payments', ['payment_number' => 'PAY-FIN-1']);
        $this->assertDatabaseHas('bookings', ['booking_number' => 'BK-FIN-1']);
        $this->assertTrue(ActivityLog::where('action', 'mistri.archived')->exists());

        // 3. Missing optional table handling: dropping mistri_payouts returns 0 without SQL error
        $partner3 = User::factory()->create(['name' => 'Optional Table Mistri', 'phone' => '+919876507777', 'status' => UserStatus::Active]);
        $partner3->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $partner3->id,
            'provider_code' => 'MST-OPT-3',
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
        ]);
        Schema::dropIfExists('mistri_payouts');
        $depsWithoutPayouts = app(MistriManagementService::class)->inspectMistriDependencies($data['admin'], $partner3->id);
        $this->assertSame(0, $depsWithoutPayouts['payouts']);
        $this->assertSame(0, $depsWithoutPayouts['earnings']);
    }

    public function test_soft_deleted_booking_prevents_permanent_delete_and_triggers_archive(): void
    {
        $data = $this->seedApprovedPartner();

        $booking = Booking::create([
            'booking_number' => 'BK-SOFTDEL-1',
            'customer_id' => $data['customer']->id,
            'mistri_id' => $data['partner']->id,
            'service_id' => $data['srv1']->id,
            'service_area_id' => $data['area1']->id,
            'status' => BookingStatus::Cancelled,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Ranaghat'],
            'problem_description' => 'Soft deleted booking test',
            'service_name_snapshot' => 'Fan Installation',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 350,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 350,
            'request_expires_at' => now()->addHours(2),
        ]);
        $booking->delete(); // Soft-delete the booking

        // Reproduce the root-cause condition: Eloquent reports 0, DB has 1
        $this->assertSame(0, Booking::where('mistri_id', $data['partner']->id)->count());
        $this->assertSame(1, DB::table('bookings')->where('mistri_id', $data['partner']->id)->count());

        $this->actingAs($data['admin']);

        Livewire::test(AdminMistrisIndex::class)
            ->call('confirmDeleteMistri', $data['partner']->id)
            ->assertSet('deleteDependencies.bookings', 1)
            ->assertSet('deleteDependencies.has_history', true)
            ->set('deleteReason', 'Cleanup attempt on soft-deleted booking')
            ->call('executeDeleteMistri')
            ->assertSee('archived safely');

        $this->assertNotNull(User::withTrashed()->find($data['partner']->id));
        $this->assertDatabaseHas('bookings', ['booking_number' => 'BK-SOFTDEL-1']);
        $this->assertTrue(ActivityLog::where('action', 'mistri.archived')->exists());
    }

    public function test_foreign_key_query_exception_fallback_rolls_back_cleanly_without_exposing_sql(): void
    {
        $data = $this->seedApprovedPartner();

        // Simulate an unmapped FK constraint by adding a temporary SQLite trigger or mocking Log + throwing QueryException
        // Here we create a clean Mistri with a profile, and attach an unexpected FK row via a temporary table with RESTRICT
        $cleanUser = User::factory()->create(['name' => 'FK Fallback Mistri', 'phone' => '+919876506666', 'status' => UserStatus::Active]);
        $cleanUser->assignRole('mistri');
        $cleanProfile = MistriProfile::create([
            'user_id' => $cleanUser->id,
            'provider_code' => 'MST-FK-FALLBACK',
            'verification_status' => MistriVerificationStatus::Pending,
            'application_status' => PartnerApplicationStatus::Draft,
        ]);

        // Create a temporary table referencing users(id) ON DELETE RESTRICT not in the known list
        DB::statement('CREATE TABLE temp_fk_guard (id INTEGER PRIMARY KEY AUTOINCREMENT, ref_user_id INTEGER NOT NULL, FOREIGN KEY (ref_user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        DB::table('temp_fk_guard')->insert(['ref_user_id' => $cleanUser->id]);

        $this->actingAs($data['admin']);

        Livewire::test(AdminMistrisIndex::class)
            ->call('confirmDeleteMistri', $cleanUser->id)
            ->set('deleteReason', 'Trigger FK fallback')
            ->call('executeDeleteMistri')
            ->assertSee('historical or protected records')
            ->assertDontSee('SQLSTATE');

        // Transaction rolled back: both User and MistriProfile remain intact
        $this->assertNotNull(User::find($cleanUser->id));
        $this->assertNotNull(MistriProfile::find($cleanProfile->id));
    }
}
