<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Admin\Support\Index as SupportIndex;
use App\Livewire\Admin\Support\Show as SupportShow;
use App\Models\ActivityLog;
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

class Phase2SupportTest extends TestCase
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
            'phone' => '+9191111'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_unauthorized_users_cannot_access_admin_support_or_other_user_tickets(): void
    {
        $staffWithSupport = $this->makeUser('staff', '00004');
        $customer1 = $this->makeUser('customer', '00002');
        $customer2 = $this->makeUser('customer', '00003');

        $this->actingAs($customer1, 'web')->get('/admin/support')->assertForbidden();
        Sanctum::actingAs($customer1, ['customer']);
        $this->getJson('/api/v1/admin/support')->assertForbidden();

        $resp = $this->postJson('/api/v1/customer/support', [
            'subject' => 'Login issue',
            'description' => 'Cannot verify OTP on device.',
            'category' => 'account_login',
        ])->assertStatus(201);
        $ticketId = (int) $resp->json('data.id');

        // Staff with support.manage cannot assign or escalate without support.assign / support.escalate
        Sanctum::actingAs($staffWithSupport, ['staff']);
        $this->postJson("/api/v1/admin/support/{$ticketId}/assign", ['assigned_to' => $staffWithSupport->id])->assertForbidden();
        $this->postJson("/api/v1/admin/support/{$ticketId}/escalate", ['reason' => 'Test'])->assertForbidden();

        Sanctum::actingAs($customer2, ['customer']);
        $this->getJson("/api/v1/customer/support/{$ticketId}")->assertForbidden();
        $this->postJson("/api/v1/customer/support/{$ticketId}/reply", ['message' => 'Hi'])->assertForbidden();
    }

    public function test_support_lifecycle_internal_notes_privacy_attachments_escalation_and_notifications(): void
    {
        Storage::fake('local');

        $admin = $this->makeUser('admin', '00011');
        $customer = $this->makeUser('customer', '00012');
        $mistri = $this->makeUser('mistri', '00013');

        // Customer creates ticket with private attachment
        Sanctum::actingAs($customer, ['customer']);
        $file = UploadedFile::fake()->image('proof.png');
        $cResp = $this->post('/api/v1/customer/support', [
            'subject' => 'Payment mismatch',
            'description' => 'Charged extra amount.',
            'category' => 'payment_issue',
            'attachments' => [$file],
        ], ['Accept' => 'application/json'])->assertStatus(201);

        $ticketId = (int) $cResp->json('data.id');
        $attachment = SupportTicketAttachment::query()->where('support_ticket_id', $ticketId)->firstOrFail();
        $this->assertSame('local', $attachment->disk);
        $this->assertStringNotContainsString($attachment->file_path, $cResp->getContent());

        // Customer can stream own attachment; Mistri cannot
        $this->get("/api/v1/customer/support/attachments/{$attachment->id}")->assertOk();
        Sanctum::actingAs($mistri, ['mistri']);
        $this->get("/api/v1/mistri/support/attachments/{$attachment->id}")->assertForbidden();

        // Mistri creates own ticket
        $mResp = $this->postJson('/api/v1/mistri/support', [
            'subject' => 'Payout question',
            'description' => 'When will payout settle?',
            'category' => 'payment_issue',
        ])->assertStatus(201);
        $this->assertSame('mistri', $mResp->json('data.user_type'));

        // Admin assigns, adds internal note + public reply, escalates, resolves
        Sanctum::actingAs($admin, ['admin']);
        $this->postJson("/api/v1/admin/support/{$ticketId}/assign", ['assigned_to' => $admin->id])->assertOk();

        $this->postJson("/api/v1/admin/support/{$ticketId}/reply", [
            'message' => 'SECRET_INTERNAL_INVESTIGATION_NOTE',
            'is_internal' => true,
        ])->assertStatus(201);

        $this->postJson("/api/v1/admin/support/{$ticketId}/reply", [
            'message' => 'We are checking your payment receipt.',
            'is_internal' => false,
        ])->assertStatus(201);

        $this->postJson("/api/v1/admin/support/{$ticketId}/escalate", [
            'reason' => 'Requires finance team audit',
        ])->assertOk();

        $this->postJson("/api/v1/admin/support/{$ticketId}/status", [
            'status' => 'resolved',
            'note' => 'Explained breakdown to customer.',
        ])->assertOk();

        // Customer views ticket: sees public reply, NEVER sees internal note!
        Sanctum::actingAs($customer, ['customer']);
        $detail = $this->getJson("/api/v1/customer/support/{$ticketId}")->assertOk();
        $this->assertStringContainsString('We are checking your payment receipt.', $detail->getContent());
        $this->assertStringNotContainsString('SECRET_INTERNAL_INVESTIGATION_NOTE', $detail->getContent());

        // Customer receives in-app notifications (created, admin reply, escalated, resolved)
        $this->assertGreaterThanOrEqual(4, $customer->unreadNotifications()->count());

        // Livewire UI renders Index and Show
        $this->actingAs($admin, 'web')->get('/admin/support')->assertOk();
        $this->actingAs($admin, 'web')->get("/admin/support/{$ticketId}")->assertOk();

        Livewire::actingAs($admin)
            ->test(SupportIndex::class)
            ->assertSee('Payment mismatch')
            ->call('switchTab', 'analytics')
            ->assertSee('Total Tickets');

        $ticket = SupportTicket::query()->findOrFail($ticketId);
        Livewire::actingAs($admin)
            ->test(SupportShow::class, ['ticket' => $ticket])
            ->assertSee('SECRET_INTERNAL_INVESTIGATION_NOTE');

        $this->assertTrue(ActivityLog::query()->where('action', 'support.ticket_assigned')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'support.ticket_escalated')->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'support.internal_note_added')->exists());
    }
}
