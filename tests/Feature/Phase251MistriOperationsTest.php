<?php

namespace Tests\Feature;

use App\Enums\MistriVerificationStatus;
use App\Enums\UserStatus;
use App\Livewire\Admin\Mistris\Availability as AvailabilityComponent;
use App\Livewire\Admin\Mistris\Categories as CategoriesComponent;
use App\Livewire\Admin\Mistris\Performance as PerformanceComponent;
use App\Livewire\Admin\Mistris\ServiceAreas as ServiceAreasComponent;
use App\Livewire\Admin\Mistris\Skills as SkillsComponent;
use App\Models\MistriAvailability;
use App\Models\MistriProfile;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use App\Services\Admin\MistriOperationsService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class Phase251MistriOperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_unauthorized_users_cannot_access_mistri_submenu_routes(): void
    {
        foreach (['categories', 'skills', 'availability', 'service-areas', 'performance'] as $sub) {
            $this->get("/admin/mistris/{$sub}")->assertRedirect('/md-control-center/login');
        }

        $staff = $this->createAdmin('staff', 'plain.staff.251@example.test');
        foreach (['categories', 'skills', 'availability', 'service-areas', 'performance'] as $sub) {
            $this->actingAs($staff, 'web')->get("/admin/mistris/{$sub}")->assertForbidden();
        }
    }

    public function test_categories_skills_availability_areas_and_details_integration(): void
    {
        $admin = $this->createAdmin('admin', 'ops.admin@example.test');
        $mistri = $this->createMistri('Jamal Uddin', '+919855500001', 'MST-2510', MistriVerificationStatus::Pending);
        $profile = $mistri->mistriProfile;

        // 1. Categories
        Livewire::actingAs($admin)
            ->test(CategoriesComponent::class)
            ->set('name', 'Electrical Service')
            ->set('sort_order', 1)
            ->call('saveCategory')
            ->assertHasNoErrors();

        $cat = ServiceCategory::query()->where('slug', 'electrical-service')->firstOrFail();

        // 2. Skills: assigning skill before category is rejected
        Livewire::actingAs($admin)
            ->test(SkillsComponent::class)
            ->set('service_category_id', (string) $cat->id)
            ->set('name', 'House Wiring')
            ->call('saveSkill')
            ->assertHasNoErrors();

        $skill = Skill::query()->where('slug', 'house-wiring')->firstOrFail();
        $ops = app(MistriOperationsService::class);

        try {
            $ops->assignSkillToMistri($admin, $profile->id, $skill->id, 'expert', 5, false);
            $this->fail('Expected ValidationException when Mistri lacks category.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('skillId', $e->errors());
        }

        // Assign category, then assign skill (unverified claim)
        Livewire::actingAs($admin)
            ->test(CategoriesComponent::class)
            ->set('selectedMistriProfileId', $profile->id)
            ->set('selectedCategoryIds', [$cat->id])
            ->call('assignToMistri')
            ->assertHasNoErrors();

        Livewire::actingAs($admin)
            ->test(SkillsComponent::class)
            ->set('assignMistriProfileId', (string) $profile->id)
            ->set('assignSkillId', (string) $skill->id)
            ->set('proficiencyLevel', 'expert')
            ->set('experienceYears', 5)
            ->set('isVerifiedClaim', false)
            ->call('assignSkill')
            ->assertHasNoErrors();

        // 3. Availability: slot + overlap rejection + leave range validation
        Livewire::actingAs($admin)
            ->test(AvailabilityComponent::class)
            ->set('selectedProfileId', (string) $profile->id)
            ->set('dayOfWeek', 1)
            ->set('startTime', '09:00')
            ->set('endTime', '13:00')
            ->call('addSlot')
            ->assertHasNoErrors()
            ->set('startTime', '12:00')
            ->set('endTime', '15:00')
            ->call('addSlot')
            ->assertHasErrors(['startTime'])
            ->set('leaveStartDate', '2026-12-20')
            ->set('leaveEndDate', '2026-12-18')
            ->call('addLeave')
            ->assertHasErrors(['endDate']);

        // Unverified Mistri with availability still cannot accept jobs
        $this->assertFalse($profile->fresh()->canAcceptJobs());

        // 4. Service Areas
        Livewire::actingAs($admin)
            ->test(ServiceAreasComponent::class)
            ->set('city_name', 'Kolkata')
            ->set('state', 'West Bengal')
            ->set('area_name', 'Salt Lake')
            ->set('pincode', '700091')
            ->call('createArea')
            ->assertHasNoErrors();

        $area = ServiceArea::query()->where('name', 'Salt Lake')->firstOrFail();

        Livewire::actingAs($admin)
            ->test(ServiceAreasComponent::class)
            ->set('assignMistriProfileId', (string) $profile->id)
            ->set('assignServiceAreaId', (string) $area->id)
            ->set('assignRadiusKm', 8)
            ->set('isPrimary', true)
            ->call('assignArea')
            ->assertHasNoErrors();

        // 5. Mistri Details & Performance pages
        $this->actingAs($admin, 'web')
            ->get("/admin/mistris/{$mistri->id}")
            ->assertOk()
            ->assertSee('Electrical Service')
            ->assertSee('House Wiring')
            ->assertSee('Pending Verification')
            ->assertSee('09:00:00 - 13:00:00')
            ->assertSee('Salt Lake');

        Livewire::actingAs($admin)
            ->test(PerformanceComponent::class)
            ->assertSee('MST-2510')
            ->assertSee('Mistri Performance Overview')
            ->assertSee('Active');
    }

    public function test_mistri_self_service_api_endpoints_and_isolation(): void
    {
        $mistri1 = $this->createMistri('Self Mistri 1', '+919866600001', 'MST-SELF-1', MistriVerificationStatus::Verified);
        $mistri2 = $this->createMistri('Self Mistri 2', '+919866600002', 'MST-SELF-2', MistriVerificationStatus::Verified);

        $slot2 = MistriAvailability::create([
            'mistri_profile_id' => $mistri2->mistriProfile->id,
            'day_of_week' => 2,
            'start_time' => '10:00:00',
            'end_time' => '14:00:00',
            'is_active' => true,
        ]);

        Sanctum::actingAs($mistri1, ['mistri']);

        $this->getJson('/api/v1/mistri/categories-skills')->assertOk()->assertJsonPath('success', true);
        $this->getJson('/api/v1/mistri/service-areas')->assertOk()->assertJsonPath('success', true);

        $this->postJson('/api/v1/mistri/availability/slots', [
            'day_of_week' => 1,
            'start_time' => '09:00',
            'end_time' => '12:00',
        ])->assertCreated();

        $this->getJson('/api/v1/mistri/availability')
            ->assertOk()
            ->assertJsonPath('data.can_accept_jobs', true);

        // Cannot delete another Mistri's availability slot
        $this->deleteJson("/api/v1/mistri/availability/slots/{$slot2->id}")->assertNotFound();

        // Customer token cannot access Mistri endpoints
        $customer = User::create([
            'name' => 'Cust',
            'phone' => '+919866600003',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');
        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/mistri/availability')->assertForbidden();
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
        ]);

        return $user;
    }
}
