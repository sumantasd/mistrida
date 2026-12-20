<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Mistris\Archived as AdminArchivedMistris;
use App\Livewire\Admin\Mistris\ArchivedShow as AdminArchivedMistriShow;
use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriBankAccount;
use App\Models\MistriDocument;
use App\Models\MistriEarning;
use App\Models\MistriPayout;
use App\Models\MistriProfile;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\User;
use App\Services\Admin\MistriManagementService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminArchivedMistrisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    private function createMistriWithHistory(string $name, string $phone, string $code): array
    {
        $customer = User::factory()->create(['name' => 'Cust '.$code, 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        $mistri = User::factory()->create([
            'name' => $name,
            'phone' => $phone,
            'email' => strtolower($code).'@example.com',
            'status' => UserStatus::Active,
        ]);
        $mistri->assignRole('mistri');

        $profile = MistriProfile::create([
            'user_id' => $mistri->id,
            'provider_code' => $code,
            'verification_status' => MistriVerificationStatus::Verified,
            'application_status' => PartnerApplicationStatus::Approved,
            'is_available' => true,
        ]);

        $cat = ServiceCategory::firstOrCreate(['slug' => 'elec-arch'], ['name' => 'Electrical', 'is_active' => true, 'sort_order' => 1]);
        $srv = Service::firstOrCreate(['slug' => 'fan-arch'], ['category_id' => $cat->id, 'name' => 'Fan Fix', 'pricing_type' => 'fixed', 'base_price' => 400, 'is_active' => true]);
        $city = City::firstOrCreate(['slug' => 'ranaghat-arch'], ['name' => 'Ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::firstOrCreate(['pincode' => '741201', 'city_id' => $city->id], ['name' => 'Ranaghat', 'is_active' => true]);

        $profile->categories()->sync([$cat->id => ['is_active' => true]]);
        $profile->serviceAreas()->sync([$area->id => ['radius_km' => 10, 'is_primary' => true]]);

        MistriBankAccount::create([
            'mistri_profile_id' => $profile->id,
            'account_holder_name' => $name,
            'bank_name' => 'SBI',
            'account_number_encrypted' => '112233445566',
            'account_number_masked' => '********5566',
            'ifsc_code' => 'SBIN0001234',
            'account_type' => 'savings',
            'is_verified' => true,
        ]);

        MistriDocument::create([
            'mistri_profile_id' => $profile->id,
            'document_type' => 'aadhaar',
            'disk' => 'local',
            'file_path' => 'kyc/arch/aadhaar.jpg',
            'original_name' => 'aadhaar.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 1024,
            'status' => 'verified',
        ]);

        $booking = Booking::create([
            'booking_number' => 'BK-'.$code,
            'customer_id' => $customer->id,
            'mistri_id' => $mistri->id,
            'service_id' => $srv->id,
            'service_area_id' => $area->id,
            'status' => BookingStatus::Completed,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '10:00',
            'address_snapshot' => ['address_line' => 'Ranaghat'],
            'problem_description' => 'Work done',
            'service_name_snapshot' => 'Fan Fix',
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 400,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 400,
            'request_expires_at' => now()->addHours(2),
        ]);
        $booking->delete(); // Soft-deleted booking should still be visible & preserved

        $payment = Payment::create([
            'payment_number' => 'PAY-'.$code,
            'booking_id' => $booking->id,
            'customer_id' => $customer->id,
            'payment_method' => 'cash_on_service',
            'amount' => 400,
            'currency' => 'INR',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $payout = MistriPayout::create([
            'payout_number' => 'PO-'.$code,
            'mistri_id' => $mistri->id,
            'amount' => 360,
            'status' => 'processed',
        ]);

        MistriEarning::create([
            'booking_id' => $booking->id,
            'payment_id' => $payment->id,
            'mistri_id' => $mistri->id,
            'gross_amount' => 400,
            'commission_type_snapshot' => 'percentage',
            'commission_rate_snapshot' => 10,
            'commission_amount' => 40,
            'net_amount' => 360,
            'status' => 'paid',
            'payout_id' => $payout->id,
            'calculated_at' => now(),
        ]);

        return [$mistri, $profile, $booking, $payment, $payout];
    }

    public function test_archived_list_isolates_archived_mistris_supports_search_pagination_and_details(): void
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        [$archivedMistri] = $this->createMistriWithHistory('Archived Raju', '+919876511101', 'MST-ARCH-1');

        // Active mistri (must NOT appear)
        $activeMistri = User::factory()->create(['name' => 'Active Gopal', 'phone' => '+919876511102', 'status' => UserStatus::Active]);
        $activeMistri->assignRole('mistri');
        MistriProfile::create(['user_id' => $activeMistri->id, 'provider_code' => 'MST-ACT-1']);

        // Suspended but NOT archived mistri (must NOT appear)
        $suspendedMistri = User::factory()->create(['name' => 'Suspended Hari', 'phone' => '+919876511103', 'status' => UserStatus::Suspended]);
        $suspendedMistri->assignRole('mistri');
        MistriProfile::create(['user_id' => $suspendedMistri->id, 'provider_code' => 'MST-SUS-1']);

        app(MistriManagementService::class)->safeDeleteOrArchiveMistri($admin, $archivedMistri->id, 'Old inactive account');

        $this->actingAs($admin);

        // Route renders & shows only archived mistri
        $this->get(route('admin.mistris.archived'))
            ->assertOk()
            ->assertSee('Archived Raju')
            ->assertSee('Old inactive account')
            ->assertDontSee('Active Gopal')
            ->assertDontSee('Suspended Hari');

        // Search works
        Livewire::test(AdminArchivedMistris::class)
            ->set('search', 'MST-ARCH-1')
            ->assertSee('Archived Raju')
            ->set('search', 'NONEXISTENT')
            ->assertDontSee('Archived Raju');

        // Pagination works cleanly
        $page = app(MistriManagementService::class)->paginateArchivedMistris($admin, '', 1);
        $this->assertSame(1, $page->total());

        // Details page shows soft-deleted booking, earnings, payouts, masked bank, and NOT encrypted account number
        $this->get(route('admin.mistris.archived.show', $archivedMistri->id))
            ->assertOk()
            ->assertSee('Archived Raju')
            ->assertSee('BK-MST-ARCH-1')
            ->assertSee('Soft-Deleted')
            ->assertSee('PO-MST-ARCH-1')
            ->assertSee('********5566')
            ->assertDontSee('112233445566');
    }

    public function test_restore_preserves_history_keeps_unverified_and_records_audit_logs(): void
    {
        $admin = User::factory()->create(['name' => 'Admin User', 'status' => UserStatus::Active]);
        $admin->assignRole('super_admin');

        $customer = User::factory()->create(['name' => 'Unauthorized Customer', 'status' => UserStatus::Active]);
        $customer->assignRole('customer');

        [$archivedMistri, $profile] = $this->createMistriWithHistory('Restore Target', '+919876511104', 'MST-REST-1');

        $service = app(MistriManagementService::class);
        $service->safeDeleteOrArchiveMistri($admin, $archivedMistri->id, 'Seasonal break');

        // Unauthorized customer cannot restore
        try {
            $service->restoreArchivedMistri($customer, $archivedMistri->id);
            $this->fail('Customer must not be able to restore archived Mistri.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Admin restores via Livewire
        $this->actingAs($admin);
        Livewire::test(AdminArchivedMistriShow::class, ['userId' => $archivedMistri->id])
            ->call('openRestoreModal')
            ->set('restoreReason', 'Returning to platform')
            ->call('executeRestore')
            ->assertRedirect(route('admin.mistris.show', $archivedMistri->id));

        $restoredUser = User::findOrFail($archivedMistri->id);
        $restoredProfile = $restoredUser->mistriProfile;

        // Restored, but unavailable & pending Admin verification (not auto-approved)
        $this->assertFalse($restoredUser->trashed());
        $this->assertFalse((bool) $restoredProfile->is_available);
        $this->assertEquals(MistriVerificationStatus::Pending, $restoredProfile->verification_status);
        $this->assertEquals(PartnerApplicationStatus::PendingReview, $restoredProfile->application_status);
        $this->assertFalse($restoredProfile->canAcceptJobs());

        // Booking, earning, commission rate, payout, and KYC records preserved intact
        $this->assertDatabaseHas('bookings', ['booking_number' => 'BK-MST-REST-1', 'service_base_price_snapshot' => 400]);
        $this->assertDatabaseHas('mistri_earnings', ['mistri_id' => $archivedMistri->id, 'commission_rate_snapshot' => 10, 'net_amount' => 360]);
        $this->assertDatabaseHas('mistri_payouts', ['payout_number' => 'PO-MST-REST-1', 'amount' => 360]);
        $this->assertDatabaseHas('mistri_documents', ['mistri_profile_id' => $profile->id, 'status' => 'verified']);

        // Archive & restore audit logs recorded
        $this->assertTrue(ActivityLog::where('action', 'mistri.archived')->where('subject_id', $archivedMistri->id)->exists());
        $this->assertTrue(ActivityLog::where('action', 'mistri.restored')->where('subject_id', $archivedMistri->id)->exists());

        // Duplicate restore blocked
        try {
            $service->restoreArchivedMistri($admin, $archivedMistri->id);
            $this->fail('Duplicate restore should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('restore', $e->errors());
        }
    }
}
