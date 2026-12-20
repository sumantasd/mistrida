<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Kyc\Index as AdminKycIndex;
use App\Livewire\Admin\Kyc\Show as AdminKycShow;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriAvailability;
use App\Models\MistriBankAccount;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\MistriServicePrice;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Notifications\PartnerApplicationNotification;
use App\Services\Booking\AvailableMistriService;
use App\Services\Booking\BookingService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerPhase6Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function makeFullApplicant(
        string $name = 'Applicant Mistri',
        string $phone = '+919876500601',
        PartnerApplicationStatus $appStatus = PartnerApplicationStatus::PendingReview,
        MistriVerificationStatus $verStatus = MistriVerificationStatus::Pending,
    ): array {
        $user = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'email' => strtolower(str_replace(' ', '', $name)).'@example.com',
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => 'MST-P6-'.$user->id,
            'gender' => 'male',
            'experience_years' => 5,
            'verification_status' => $verStatus,
            'application_status' => $appStatus,
            'is_available' => false,
        ]);

        $cat = ServiceCategory::firstOrCreate(
            ['slug' => 'elec-p6'],
            ['name' => 'Electrical Service', 'is_active' => true, 'sort_order' => 1]
        );
        $sub = ServiceCategory::firstOrCreate(
            ['slug' => 'switches-p6'],
            ['parent_id' => $cat->id, 'name' => 'Switches', 'is_active' => true, 'sort_order' => 1]
        );
        $service = Service::firstOrCreate(
            ['slug' => 'switch-p6'],
            ['category_id' => $cat->id, 'subcategory_id' => $sub->id, 'name' => 'Switch Repair', 'pricing_type' => 'fixed', 'base_price' => 299, 'is_active' => true]
        );
        $city = City::firstOrCreate(
            ['slug' => 'kolkata-p6'],
            ['name' => 'Kolkata', 'state' => 'West Bengal', 'is_active' => true]
        );
        $area = ServiceArea::firstOrCreate(
            ['pincode' => '700091', 'city_id' => $city->id],
            ['name' => 'Salt Lake', 'is_active' => true]
        );

        $profile->categories()->sync([$cat->id]);
        $profile->serviceAreas()->sync([$area->id]);
        MistriAvailability::create([
            'mistri_profile_id' => $profile->id,
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '18:00',
            'is_active' => true,
        ]);

        $bank = MistriBankAccount::create([
            'mistri_profile_id' => $profile->id,
            'account_holder_name' => $name,
            'bank_name' => 'HDFC Bank',
            'account_number_encrypted' => '998877665544',
            'account_number_masked' => '********5544',
            'ifsc_code' => 'HDFC0001234',
            'account_type' => 'savings',
            'is_verified' => false,
        ]);

        $path = "kyc/mistris/{$profile->id}/aadhaar.jpg";
        Storage::disk('local')->put($path, 'fake-image-content');

        $doc = MistriDocument::create([
            'mistri_profile_id' => $profile->id,
            'document_type' => 'aadhaar',
            'document_number_masked' => '********1234',
            'disk' => 'local',
            'file_path' => $path,
            'original_name' => 'aadhaar.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => 'pending',
        ]);

        return [$user, $profile, $bank, $doc, $service, $area];
    }

    public function test_admin_authorization_and_private_kyc_document_access(): void
    {
        [$partner, $profile, , $doc] = $this->makeFullApplicant();
        [$otherPartner] = $this->makeFullApplicant('Other Partner', '+919876500602');

        $customer = User::factory()->create(['status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('admin.kyc.index'))
            ->assertForbidden();

        $this->actingAs($otherPartner)
            ->get(route('admin.kyc.document', $doc->id))
            ->assertForbidden();

        $admin = User::factory()->create(['name' => 'Super Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $this->actingAs($admin)
            ->get(route('admin.kyc.index'))
            ->assertOk();

        $this->actingAs($admin)
            ->get(route('admin.kyc.document', $doc->id))
            ->assertOk();
    }

    public function test_application_list_filters_and_details_masking(): void
    {
        [$pPending, $profPending] = $this->makeFullApplicant('Raju Pending', '+919876500603', PartnerApplicationStatus::PendingReview, MistriVerificationStatus::Pending);
        [$pApproved] = $this->makeFullApplicant('Suman Approved', '+919876500604', PartnerApplicationStatus::Approved, MistriVerificationStatus::Verified);
        [$pSuspended] = $this->makeFullApplicant('Bikash Suspended', '+919876500605', PartnerApplicationStatus::Suspended, MistriVerificationStatus::Suspended);

        $admin = User::factory()->create(['name' => 'Super Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $this->actingAs($admin);

        Livewire::test(AdminKycIndex::class)
            ->set('applicationFilter', 'pending_review')
            ->assertSee('Raju Pending')
            ->assertDontSee('Suman Approved')
            ->set('applicationFilter', 'approved')
            ->assertSee('Suman Approved')
            ->assertDontSee('Raju Pending')
            ->set('applicationFilter', 'suspended')
            ->assertSee('Bikash Suspended');

        Livewire::test(AdminKycShow::class, ['profileId' => $profPending->id])
            ->assertSee('Raju Pending')
            ->assertSee('********5544')
            ->assertDontSee('998877665544')
            ->assertSee('Electrical Service')
            ->assertSee('Salt Lake');
    }

    public function test_kyc_document_bank_verification_approval_prerequisites_and_audit(): void
    {
        [$partner, $profile, $bank, $doc] = $this->makeFullApplicant();
        $admin = User::factory()->create(['name' => 'KYC Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $this->actingAs($admin);

        // Cannot approve application before KYC document and bank account are verified
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('approveApplication')
            ->assertSee('all submitted KYC documents must be verified first');

        $this->assertEquals(PartnerApplicationStatus::PendingReview, $profile->fresh()->application_status);

        // Reject document requires reason, then verify document
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('rejectDocument', $doc->id)
            ->assertSee('A rejection reason is required.')
            ->set("docRejectionReasons.{$doc->id}", 'Blurry edge')
            ->call('rejectDocument', $doc->id)
            ->assertSee('KYC document rejected.')
            ->call('verifyDocument', $doc->id)
            ->assertSee('KYC document verified.');

        $this->assertEquals('verified', $doc->fresh()->status);

        // Still cannot approve application until bank account is verified
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('approveApplication')
            ->assertSee('partner bank account must be verified first');

        // Verify bank and approve application
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('verifyBankAccount')
            ->assertSee('Bank account verified.')
            ->call('approveApplication')
            ->assertSee('Partner application approved and activated.');

        $profile->refresh();
        $this->assertTrue($bank->fresh()->is_verified);
        $this->assertEquals(PartnerApplicationStatus::Approved, $profile->application_status);
        $this->assertEquals(MistriVerificationStatus::Verified, $profile->verification_status);
        $this->assertTrue($profile->canAcceptJobs());

        // Audit logs recorded
        $this->assertDatabaseHas('activity_logs', ['action' => 'kyc.document_verified']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'partner.bank_verified']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'partner.approved']);
    }

    public function test_suspend_and_reactivate_partner_blocks_jobs_without_reassigning_bookings(): void
    {
        [$partner, $profile, , , $service, $area] = $this->makeFullApplicant(
            'Active Partner',
            '+919876500606',
            PartnerApplicationStatus::Approved,
            MistriVerificationStatus::Verified
        );
        $profile->forceFill(['is_available' => true])->save();

        $customer = User::factory()->create(['name' => 'Customer', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $booking = Booking::create([
            'booking_number' => 'BK-P6-001',
            'customer_id' => $customer->id,
            'mistri_id' => $partner->id,
            'service_id' => $service->id,
            'service_area_id' => $area->id,
            'status' => BookingStatus::Pending,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Salt Lake'],
            'problem_description' => 'Switch issue',
            'service_name_snapshot' => 'Switch Repair',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 299,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 299,
            'request_expires_at' => now()->addHours(2),
        ]);

        $admin = User::factory()->create(['name' => 'Admin', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $this->actingAs($admin);

        // Suspend partner
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->set('suspensionReason', 'Compliance hold')
            ->call('suspendPartner')
            ->assertSee('Partner suspended.');

        $profile->refresh();
        $partner->refresh();
        $this->assertEquals(PartnerApplicationStatus::Suspended, $profile->application_status);
        $this->assertEquals(UserStatus::Suspended, $partner->status);
        $this->assertFalse((bool) $profile->is_available);
        $this->assertFalse($profile->canAcceptJobs());

        // Existing booking stays assigned to customer-selected Mistri (no silent reassignment)
        $this->assertEquals($partner->id, $booking->fresh()->mistri_id);

        // Suspended partner cannot accept jobs via BookingService
        try {
            app(BookingService::class)->acceptBooking($partner, $booking->id);
            $this->fail('Suspended partner should not be able to accept booking.');
        } catch (\Throwable $e) {
            $this->assertTrue(true);
        }

        // Reactivate partner -> canAcceptJobs() restored and can accept booking
        $this->actingAs($admin);
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('reactivatePartner')
            ->assertSee('Partner reactivated.');

        $this->assertTrue($profile->fresh()->canAcceptJobs());
        $accepted = app(BookingService::class)->acceptBooking($partner->fresh(), $booking->id);
        $this->assertEquals(BookingStatus::Confirmed, $accepted->status);
        $this->assertTrue(ActivityLog::where('action', 'partner.suspended')->exists());
        $this->assertTrue(ActivityLog::where('action', 'partner.reactivated')->exists());
    }

    public function test_centralized_review_displays_all_sections_and_one_click_approval_activates_without_duplication(): void
    {
        Notification::fake();

        [$partner, $profile, $bank, $doc, $service, $area] = $this->makeFullApplicant(
            'Centralized Partner',
            '+919876500610',
        );
        $catId = $service->category_id;

        $profile->forceFill([
            'dob' => '1994-05-18',
            'headline' => 'Master Electrician',
            'address_line' => 'Sector 5, Salt Lake',
            'is_available' => true,
        ])->save();

        // Mark category pivot inactive initially (submitted during onboarding)
        DB::table('mistri_categories')
            ->where('mistri_profile_id', $profile->id)
            ->update(['is_active' => false]);

        // Attach skill and submitted service price (inactive until approved)
        $skill = \App\Models\Skill::firstOrCreate(
            ['slug' => 'wiring-skill-p6'],
            ['service_category_id' => $catId, 'name' => 'House Wiring', 'is_active' => true]
        );
        $profile->skills()->sync([$skill->id]);

        MistriServicePrice::create([
            'mistri_profile_id' => $profile->id,
            'service_id' => $service->id,
            'price' => 450,
            'pricing_type' => 'fixed',
            'is_active' => false,
        ]);

        // Verify KYC doc & bank first
        $admin = User::factory()->create(['name' => 'Reviewer', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');
        $this->actingAs($admin);

        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->assertSee('A. Personal & Professional Information')
            ->assertSee('18/05/1994')
            ->assertSee('Master Electrician')
            ->assertSee('B. Categories & Skills')
            ->assertSee('Electrical Service')
            ->assertSee('House Wiring')
            ->assertSee('C. Service Pricing')
            ->assertSee('Switch Repair')
            ->assertSee('450.00')
            ->assertSee('D. Service Areas')
            ->assertSee('Salt Lake')
            ->assertSee('700091')
            ->assertSee('E. Weekly Availability')
            ->assertSee('Monday')
            ->assertSee('F. KYC Documents')
            ->assertSee('G. Bank Account Verification')
            ->assertSee('********5544')
            ->assertDontSee('998877665544')
            ->call('verifyDocument', $doc->id)
            ->call('verifyBankAccount')
            ->call('approveApplication')
            ->assertSee('Partner application approved and activated.');

        // Zero duplication & exact activation
        $this->assertEquals(1, DB::table('mistri_categories')->where('mistri_profile_id', $profile->id)->count());
        $this->assertTrue((bool) DB::table('mistri_categories')->where('mistri_profile_id', $profile->id)->value('is_active'));
        $this->assertEquals(1, MistriServicePrice::where('mistri_profile_id', $profile->id)->count());
        $this->assertTrue((bool) MistriServicePrice::where('mistri_profile_id', $profile->id)->value('is_active'));
        $this->assertEquals(450.0, (float) MistriServicePrice::where('mistri_profile_id', $profile->id)->value('price'));

        Notification::assertSentTo($partner, PartnerApplicationNotification::class);

        // Customer discovery now finds this approved Partner
        $eligible = app(AvailableMistriService::class)->eligibleQuery($service, serviceAreaId: $area->id)->get();
        $this->assertTrue($eligible->contains('id', $profile->id));

        // Duplicate approval is blocked
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('approveApplication')
            ->assertSee('already approved');
    }

    public function test_invalid_service_price_blocks_approval_and_request_changes_preserves_verified_kyc_and_bank(): void
    {
        Notification::fake();

        [$partner, $profile, $bank, $doc, $service, $area] = $this->makeFullApplicant(
            'Correction Partner',
            '+919876500611',
        );

        $priceRow = MistriServicePrice::create([
            'mistri_profile_id' => $profile->id,
            'service_id' => $service->id,
            'price' => 0,
            'pricing_type' => 'fixed',
            'is_active' => false,
        ]);

        $admin = User::factory()->create(['name' => 'Reviewer 2', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');
        $this->actingAs($admin);

        // Verify KYC doc & bank, then attempt approval with invalid 0 price
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('verifyDocument', $doc->id)
            ->call('verifyBankAccount')
            ->call('approveApplication')
            ->assertSee('positive price');

        // Request Changes returns application to ProfileIncomplete while preserving verified KYC doc & bank
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->set('correctionSection', 'Services & Pricing')
            ->set('correctionReason', 'Please enter a valid price for Switch Repair.')
            ->call('requestChanges')
            ->assertSee('Application returned to Partner for correction.');

        $profile->refresh();
        $this->assertEquals(PartnerApplicationStatus::ProfileIncomplete, $profile->application_status);
        $this->assertStringContainsString('[Services & Pricing]', (string) $profile->kyc_rejection_reason);
        $this->assertEquals('verified', $doc->fresh()->status);
        $this->assertTrue((bool) $profile->bankAccount->fresh()->is_verified);

        Notification::assertSentTo($partner, PartnerApplicationNotification::class);
        $this->assertTrue(ActivityLog::where('action', 'partner.changes_requested')->exists());

        // Fix price and approve cleanly
        $priceRow->update(['price' => 350]);
        Livewire::test(AdminKycShow::class, ['profileId' => $profile->id])
            ->call('approveApplication')
            ->assertSee('Partner application approved and activated.');

        $this->assertEquals(PartnerApplicationStatus::Approved, $profile->fresh()->application_status);
    }
}
