<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\MistriVerificationStatus;
use App\Enums\PartnerApplicationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Support\Index as AdminSupportIndex;
use App\Livewire\Admin\Support\Show as AdminSupportShow;
use App\Livewire\Customer\SafetyComplaints as CustomerSafetyComplaints;
use App\Livewire\Partner\SafetyComplaints as PartnerSafetyComplaints;
use App\Models\Booking;
use App\Models\City;
use App\Models\MistriProfile;
use App\Models\Service;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class SafetyComplaintsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private User $otherCustomer;
    private User $mistri;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'phone' => '+919600001001',
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');

        $this->customer = User::factory()->create([
            'name' => 'Customer One',
            'phone' => '+919600001002',
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');

        $this->otherCustomer = User::factory()->create([
            'name' => 'Customer Two',
            'phone' => '+919600001003',
            'status' => UserStatus::Active,
        ]);
        $this->otherCustomer->assignRole('customer');

        $city = City::query()->create(['name' => 'Ranaghat', 'slug' => 'ranaghat', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::query()->create(['city_id' => $city->id, 'name' => 'Ranaghat Town', 'is_active' => true]);
        $category = ServiceCategory::query()->create(['name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        $service = Service::query()->create([
            'category_id' => $category->id,
            'name' => 'Ceiling Fan Repair',
            'slug' => 'ceiling-fan-repair',
            'pricing_type' => 'fixed',
            'base_price' => 299,
            'is_active' => true,
        ]);

        $this->mistri = User::factory()->create([
            'name' => 'Jayanta Mistri',
            'phone' => '+919600001004',
            'status' => UserStatus::Active,
        ]);
        $this->mistri->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'city_id' => $city->id,
            'provider_code' => 'MST-SAFE1',
            'application_status' => PartnerApplicationStatus::Approved,
            'verification_status' => MistriVerificationStatus::Verified,
            'is_active' => true,
            'is_available' => true,
        ]);

        $this->booking = Booking::query()->create([
            'booking_number' => 'BK-SAFE-1001',
            'customer_id' => $this->customer->id,
            'mistri_id' => $this->mistri->id,
            'service_id' => $service->id,
            'service_area_id' => $area->id,
            'status' => BookingStatus::Completed,
            'service_name_snapshot' => $service->name,
            'pricing_type_snapshot' => 'fixed',
            'service_base_price_snapshot' => 299,
            'inspection_fee_snapshot' => 0,
            'addons_total_snapshot' => 0,
            'discount_amount_snapshot' => 0,
            'estimated_total_snapshot' => 299,
            'scheduled_date' => now()->toDateString(),
            'scheduled_time' => '11:00 AM',
            'request_expires_at' => now()->addHour(),
            'address_snapshot' => ['line_1' => 'Ranaghat'],
            'problem_description' => 'Fan not spinning',
        ]);
    }

    public function test_guest_users_cannot_see_sidebar_link_or_access_safety_complaints(): void
    {
        $this->get(route('website.home'))
            ->assertOk()
            ->assertDontSee('Safety &amp; Complaints', false)
            ->assertDontSee('Safety & Complaints');

        $this->get(route('customer.safety-complaints'))->assertRedirect();
        $this->get(route('partner.safety-complaints'))->assertRedirect();

        $this->getJson('/api/v1/customer/safety-complaints')->assertUnauthorized();
        $this->getJson('/api/v1/mistri/safety-complaints')->assertUnauthorized();
    }

    public function test_customer_can_submit_track_and_view_private_evidence_and_logout_revokes_access(): void
    {
        Storage::fake('local');

        $this->actingAs($this->customer);

        $this->get(route('website.home'))
            ->assertOk()
            ->assertSee('Legal &amp; Policies', false)
            ->assertSee('Safety &amp; Complaints', false)
            ->assertSee('Report Misconduct / Safety Issue');

        // Cross-role isolation: Customer cannot access Partner safety complaints
        $this->get(route('partner.safety-complaints'))->assertForbidden();

        $this->get(route('customer.safety-complaints'))
            ->assertOk()
            ->assertSee('If you are in immediate danger');

        $evidence = UploadedFile::fake()->image('evidence.jpg', 640, 480);

        Livewire::test(CustomerSafetyComplaints::class)
            ->set('bookingId', (string) $this->booking->id)
            ->set('category', 'misbehaviour')
            ->set('description', 'Partner used rude and disrespectful language during the visit.')
            ->set('attachments', [$evidence])
            ->call('submitComplaint')
            ->assertHasNoErrors();

        $complaint = SupportTicket::query()->where('is_safety_complaint', true)->first();
        $this->assertNotNull($complaint);
        $this->assertStringStartsWith('CMP-', $complaint->complaint_code);
        $this->assertSame($this->customer->id, $complaint->user_id);
        $this->assertSame($this->mistri->id, $complaint->reported_user_id);
        $this->assertSame('mistri', $complaint->reported_user_type);
        $this->assertSame('pending', $complaint->safety_status);

        $attachment = SupportTicketAttachment::query()->where('support_ticket_id', $complaint->id)->first();
        $this->assertNotNull($attachment);
        Storage::disk('local')->assertExists($attachment->file_path);

        // Owner can stream private attachment
        $this->get(route('customer.safety-complaints.attachment', $attachment))->assertOk();

        // Logout revokes web access
        $this->post(route('logout'));
        $this->assertGuest('web');
        $this->get(route('customer.safety-complaints'))->assertRedirect();

        // Cross-user access is forbidden
        $this->actingAs($this->otherCustomer);
        $this->get(route('customer.safety-complaints.attachment', $attachment))->assertForbidden();

        Sanctum::actingAs($this->otherCustomer, ['customer']);
        $this->getJson("/api/v1/customer/safety-complaints/{$complaint->id}")->assertForbidden();
    }

    public function test_partner_can_submit_safety_complaint_against_customer_and_duplicate_is_blocked(): void
    {
        $this->actingAs($this->mistri);

        $this->get(route('partner.safety-complaints'))
            ->assertOk()
            ->assertSee('Legal &amp; Policies', false)
            ->assertSee('Safety &amp; Complaints', false);

        // Cross-role isolation: Partner cannot access Customer safety complaints
        $this->get(route('customer.safety-complaints'))->assertForbidden();

        Livewire::test(PartnerSafetyComplaints::class)
            ->set('bookingId', (string) $this->booking->id)
            ->set('category', 'other_misconduct')
            ->set('description', 'Customer refused to pay the agreed service amount after completion.')
            ->call('submitComplaint')
            ->assertHasNoErrors();

        $complaint = SupportTicket::query()
            ->where('user_id', $this->mistri->id)
            ->where('is_safety_complaint', true)
            ->first();

        $this->assertNotNull($complaint);
        $this->assertSame($this->customer->id, $complaint->reported_user_id);
        $this->assertSame('customer', $complaint->reported_user_type);

        // Duplicate open complaint for same booking & category is blocked
        Sanctum::actingAs($this->mistri, ['mistri']);
        $this->postJson('/api/v1/mistri/safety-complaints', [
            'booking_id' => $this->booking->id,
            'category' => 'other_misconduct',
            'description' => 'Submitting duplicate complaint for the same booking and category.',
        ])->assertUnprocessable();
    }

    public function test_admin_can_investigate_add_private_notes_update_status_and_suspend_reported_user(): void
    {
        Sanctum::actingAs($this->customer, ['customer']);
        $createResponse = $this->postJson('/api/v1/customer/safety-complaints', [
            'booking_id' => $this->booking->id,
            'category' => 'threats_harassment',
            'description' => 'Serious verbal harassment reported by customer after visit.',
        ])->assertCreated();

        $complaintId = $createResponse->json('data.id');
        $complaintCode = $createResponse->json('data.complaint_code');

        $this->actingAs($this->admin);

        // Admin index can filter safety complaints and search by complaint code
        Livewire::test(AdminSupportIndex::class)
            ->call('switchTab', 'safety_complaints')
            ->set('search', $complaintCode)
            ->assertSee($complaintCode)
            ->assertSee('BK-SAFE-1001');

        // Admin adds internal note and updates status
        $ticketModel = SupportTicket::query()->findOrFail($complaintId);
        Livewire::test(AdminSupportShow::class, ['ticket' => $ticketModel])
            ->assertSee('Jayanta Mistri')
            ->set('replyMessage', 'Internal review: contacted customer for call recording.')
            ->set('isInternal', true)
            ->call('sendReply')
            ->set('newSafetyStatus', 'resolved')
            ->set('resolutionNote', 'Warning issued and partner account suspended.')
            ->call('updateSafetyStatus')
            ->set('enforcementAction', 'suspend')
            ->set('enforcementReason', 'Suspended due to verified harassment complaint.')
            ->call('applySafetyEnforcement');

        $complaint = SupportTicket::query()->findOrFail($complaintId);
        $this->assertSame('resolved', $complaint->safety_status);
        $this->assertSame('Warning issued and partner account suspended.', $complaint->resolution_notes);

        // Reported party is suspended
        $this->assertSame(UserStatus::Suspended, $this->mistri->fresh()->status);

        // Reporter received notification
        $this->assertGreaterThan(0, $this->customer->notifications()->count());

        // Customer API show response must NOT expose internal admin notes
        Sanctum::actingAs($this->customer, ['customer']);
        $showResponse = $this->getJson("/api/v1/customer/safety-complaints/{$complaintId}")
            ->assertOk();
        $this->assertStringNotContainsString(
            'Internal review: contacted customer for call recording.',
            json_encode($showResponse->json()) ?: ''
        );
    }
}
