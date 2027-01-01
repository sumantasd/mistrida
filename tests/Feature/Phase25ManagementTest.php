<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Customers\Show as CustomersShow;
use App\Livewire\Admin\Kyc\Show as KycShow;
use App\Livewire\Admin\Mistris\Show as MistrisShow;
use App\Models\ActivityLog;
use App\Models\CustomerProfile;
use App\Models\MistriDocument;
use App\Models\MistriProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase25ManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_unauthorized_users_cannot_access_customer_mistri_or_kyc_routes(): void
    {
        $this->get('/admin/customers')->assertRedirect('/md-control-center/login');
        $this->get('/admin/mistris')->assertRedirect('/md-control-center/login');
        $this->get('/admin/kyc')->assertRedirect('/md-control-center/login');

        $customer = $this->createCustomer('Cust One', '+919800010001');
        $this->actingAs($customer, 'web')->get('/admin/customers')->assertForbidden();
        $this->actingAs($customer, 'web')->get('/admin/mistris')->assertForbidden();
        $this->actingAs($customer, 'web')->get('/admin/kyc')->assertForbidden();

        // Customer Sanctum token cannot access /api/v1/admin/*
        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/admin/customers')->assertForbidden();
        $this->getJson('/api/v1/admin/mistris')->assertForbidden();
        $this->getJson('/api/v1/admin/kyc')->assertForbidden();

        // Plain staff without customers.manage/mistris.manage/mistris.verify gets 403
        $staff = $this->createAdmin('staff', 'plain.staff.25@example.test');
        $this->actingAs($staff, 'web')->get('/admin/customers')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/mistris')->assertForbidden();
        $this->actingAs($staff, 'web')->get('/admin/kyc')->assertForbidden();
    }

    public function test_customer_management_crud_search_status_and_activity_logging(): void
    {
        $admin = $this->createAdmin('admin', 'admin.cust@example.test');
        $existing = $this->createCustomer('Arafat Hossain', '+919876500001', 'arafat@example.test');

        $this->actingAs($admin, 'web')
            ->get('/admin/customers')
            ->assertOk()
            ->assertSee('Arafat Hossain');

        // Create via Livewire
        Livewire::actingAs($admin)
            ->test(CustomersIndex::class)
            ->call('openCreate')
            ->set('name', 'Nusrat Jahan')
            ->set('phone', '+919876500002')
            ->set('email', 'nusrat@example.test')
            ->set('gender', 'female')
            ->call('createCustomer')
            ->assertHasNoErrors();

        $created = User::query()->where('phone', '+919876500002')->firstOrFail();
        $this->assertTrue($created->hasRole('customer'));
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'customer.created',
            'subject_id' => $created->id,
        ]);

        // View details (booking history empty state now that bookings table exists) and edit
        $this->actingAs($admin, 'web')
            ->get("/admin/customers/{$created->id}")
            ->assertOk()
            ->assertSee('No bookings recorded for this customer yet.');

        Livewire::actingAs($admin)
            ->test(CustomersShow::class, ['customerId' => $created->id])
            ->call('openEdit')
            ->set('name', 'Nusrat Jahan Updated')
            ->set('notes', 'VIP customer')
            ->call('saveCustomer')
            ->assertHasNoErrors();

        $this->assertSame('Nusrat Jahan Updated', $created->fresh()->name);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'customer.updated',
            'subject_id' => $created->id,
        ]);

        // Suspend revokes Sanctum tokens
        $created->createToken('mobile', ['customer']);
        $this->assertSame(1, $created->tokens()->count());

        Livewire::actingAs($admin)
            ->test(CustomersShow::class, ['customerId' => $created->id])
            ->call('confirmStatusChange', 'suspended')
            ->call('executeStatusChange')
            ->assertHasNoErrors();

        $this->assertSame(UserStatus::Suspended, $created->fresh()->status);
        $this->assertSame(0, $created->tokens()->count());

        // Cannot access admin account through customer show route
        $this->actingAs($admin, 'web')
            ->get("/admin/customers/{$admin->id}")
            ->assertForbidden();
    }

    public function test_mistri_management_search_edit_and_unverified_job_acceptance_guard(): void
    {
        $admin = $this->createAdmin('admin', 'admin.mistri@example.test');
        $mistri = $this->createMistri('Masud Ali', '+919811100001', 'MST-2501', MistriVerificationStatus::Pending);

        $this->actingAs($admin, 'web')
            ->get('/admin/mistris?verification=pending')
            ->assertOk()
            ->assertSee('Masud Ali')
            ->assertSee('MST-2501');

        // Editing unverified Mistri with is_available=true must keep is_available=false
        Livewire::actingAs($admin)
            ->test(MistrisShow::class, ['mistriId' => $mistri->id])
            ->call('openEdit')
            ->set('name', 'Masud Ali Pro')
            ->set('experience_years', 7)
            ->set('service_area_summary', 'Dhaka North')
            ->set('is_available', true)
            ->call('saveMistri')
            ->assertHasNoErrors();

        $mistri->refresh();
        $this->assertSame('Masud Ali Pro', $mistri->name);
        $this->assertFalse($mistri->mistriProfile->is_available);
        $this->assertFalse($mistri->mistriProfile->canAcceptJobs());

        // Suspend revokes tokens & sets status
        $mistri->createToken('mobile', ['mistri']);
        Livewire::actingAs($admin)
            ->test(MistrisShow::class, ['mistriId' => $mistri->id])
            ->call('confirmStatusChange', 'suspended')
            ->call('executeStatusChange');

        $this->assertSame(UserStatus::Suspended, $mistri->fresh()->status);
        $this->assertSame(0, $mistri->tokens()->count());
    }

    public function test_kyc_private_upload_streaming_rejection_resubmission_and_approval(): void
    {
        Storage::fake('local');

        $admin = $this->createAdmin('admin', 'admin.kyc@example.test');
        $mistri = $this->createMistri('Rubi Akter', '+919822200001', 'MST-2502', MistriVerificationStatus::Pending);
        $profile = $mistri->mistriProfile;

        $this->actingAs($admin, 'web')
            ->get("/admin/kyc/{$profile->id}")
            ->assertOk()
            ->assertSee('Rubi Akter');

        // Upload private KYC document
        $file = UploadedFile::fake()->image('nid_front.jpg', 400, 300);

        Livewire::actingAs($admin)
            ->test(KycShow::class, ['profileId' => $profile->id])
            ->set('documentType', 'nid_front')
            ->set('documentNumber', '123456789012')
            ->set('documentFile', $file)
            ->call('uploadDocument')
            ->assertHasNoErrors();

        $doc = MistriDocument::query()->where('mistri_profile_id', $profile->id)->firstOrFail();
        $this->assertSame('local', $doc->disk);
        $this->assertSame('********9012', $doc->document_number_masked);
        Storage::disk('local')->assertExists($doc->file_path);

        // Hidden fields not serialized
        $serialized = $doc->toArray();
        $this->assertArrayNotHasKey('file_path', $serialized);
        $this->assertArrayNotHasKey('disk', $serialized);

        // Activity log does not contain raw document number
        $allLogsJson = ActivityLog::query()->get()->toJson();
        $this->assertStringNotContainsString('123456789012', $allLogsJson);

        // Stream private document works for authorized admin, blocked for customer
        $this->actingAs($admin, 'web')
            ->get("/admin/kyc/documents/{$doc->id}")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $customer = $this->createCustomer('Snooping Customer', '+919899900001');
        $this->actingAs($customer, 'web')
            ->get("/admin/kyc/documents/{$doc->id}")
            ->assertForbidden();

        // Reject requires mandatory reason
        Livewire::actingAs($admin)
            ->test(KycShow::class, ['profileId' => $profile->id])
            ->call('openRejectModal')
            ->set('rejectionReason', '')
            ->call('rejectKyc')
            ->assertHasErrors(['rejectionReason']);

        Livewire::actingAs($admin)
            ->test(KycShow::class, ['profileId' => $profile->id])
            ->call('openRejectModal')
            ->set('rejectionReason', 'Image is blurry')
            ->call('rejectKyc')
            ->assertHasNoErrors();

        $profile->refresh();
        $this->assertSame(MistriVerificationStatus::Rejected, $profile->verification_status);
        $this->assertSame('Image is blurry', $profile->kyc_rejection_reason);

        // Resubmit transitions rejected -> pending
        $resubmitFile = UploadedFile::fake()->image('nid_clear.png', 500, 400);
        Livewire::actingAs($admin)
            ->test(KycShow::class, ['profileId' => $profile->id])
            ->set('documentType', 'nid_front')
            ->set('documentFile', $resubmitFile)
            ->call('uploadDocument')
            ->assertHasNoErrors();

        $this->assertSame(MistriVerificationStatus::Pending, $profile->fresh()->verification_status);

        // Approve KYC
        Livewire::actingAs($admin)
            ->test(KycShow::class, ['profileId' => $profile->id])
            ->set('approvalNotes', 'Verified NID')
            ->call('approveKyc')
            ->assertHasNoErrors();

        $profile->refresh();
        $this->assertSame(MistriVerificationStatus::Verified, $profile->verification_status);
        $this->assertSame($admin->id, $profile->verified_by);
        $this->assertNotNull($profile->verified_at);
        $this->assertTrue($profile->canAcceptJobs());
        $this->assertGreaterThanOrEqual(3, $profile->verificationLogs()->count());
    }

    public function test_admin_api_endpoints_for_customers_mistris_and_kyc(): void
    {
        $admin = $this->createAdmin('admin', 'api.admin@example.test');
        $customer = $this->createCustomer('API Customer', '+919833300001');
        $mistri = $this->createMistri('API Mistri', '+919844400001', 'MST-API-1', MistriVerificationStatus::Pending);

        Sanctum::actingAs($admin, ['*']);

        $this->getJson('/api/v1/admin/customers')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->patchJson("/api/v1/admin/customers/{$customer->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->getJson('/api/v1/admin/mistris')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->postJson("/api/v1/admin/kyc/{$mistri->mistriProfile->id}/approve", ['notes' => 'API verified'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'verified');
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

    private function createCustomer(string $name, string $phone, ?string $email = null): User
    {
        $user = User::create([
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('customer');
        CustomerProfile::create(['user_id' => $user->id]);

        return $user;
    }

    private function createMistri(string $name, string $phone, string $code, MistriVerificationStatus $vStatus): User
    {
        $user = User::create([
            'name' => $name,
            'phone' => $phone,
            'status' => UserStatus::Active,
        ]);
        $user->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $user->id,
            'provider_code' => $code,
            'verification_status' => $vStatus,
            'experience_years' => 4,
            'service_area_summary' => 'Kolkata',
        ]);

        return $user;
    }
}
