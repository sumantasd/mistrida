<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\City;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\ServiceArea;
use App\Models\ServiceCategory;
use App\Models\Skill;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SelfServiceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    protected function makeCustomer(string $suffix): User
    {
        $u = User::factory()->create([
            'phone' => '+9190100'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $u->assignRole('customer');
        CustomerProfile::create(['user_id' => $u->id]);

        return $u;
    }

    protected function makeMistri(string $suffix): User
    {
        $u = User::factory()->create([
            'phone' => '+9190200'.$suffix,
            'status' => UserStatus::Active,
        ]);
        $u->assignRole('mistri');
        MistriProfile::create([
            'user_id' => $u->id,
            'provider_code' => 'MST-SELF-'.$suffix,
        ]);

        return $u;
    }

    public function test_unauthenticated_and_cross_role_access_are_blocked(): void
    {
        $this->getJson('/api/v1/customer/profile')->assertUnauthorized();
        $this->getJson('/api/v1/mistri/profile')->assertUnauthorized();

        $customer = $this->makeCustomer('00001');
        $mistri = $this->makeMistri('00001');

        Sanctum::actingAs($customer, ['customer']);
        $this->getJson('/api/v1/mistri/profile')->assertForbidden();

        Sanctum::actingAs($mistri, ['mistri']);
        $this->getJson('/api/v1/customer/profile')->assertForbidden();
    }

    public function test_customer_profile_saved_addresses_default_and_ownership(): void
    {
        $cust1 = $this->makeCustomer('10001');
        $cust2 = $this->makeCustomer('10002');

        Sanctum::actingAs($cust1, ['customer']);

        $this->getJson('/api/v1/customer/profile')
            ->assertOk()
            ->assertJsonPath('data.id', $cust1->id);

        $this->putJson('/api/v1/customer/profile', [
            'name' => 'Aarav Sen',
            'email' => 'aarav@example.test',
            'alternate_phone' => '+919000011111',
            'gender' => 'male',
            'dob' => '1995-05-10',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Aarav Sen')
            ->assertJsonPath('data.profile.gender', 'male');

        // First address automatically becomes default
        $addr1 = $this->postJson('/api/v1/customer/addresses', [
            'label' => 'Home',
            'address_line' => '12 Park Street, Kolkata',
            'city' => 'Kolkata',
            'pincode' => '700016',
        ])->assertStatus(201)->assertJsonPath('data.is_default', true);
        $addr1Id = (int) $addr1->json('data.id');

        $addr2 = $this->postJson('/api/v1/customer/addresses', [
            'label' => 'Office',
            'address_line' => 'Salt Lake Sector V, Kolkata',
            'city' => 'Kolkata',
            'pincode' => '700091',
            'is_default' => false,
        ])->assertStatus(201)->assertJsonPath('data.is_default', false);
        $addr2Id = (int) $addr2->json('data.id');

        // Set address 2 as default
        $this->patchJson("/api/v1/customer/addresses/{$addr2Id}/default")
            ->assertOk()
            ->assertJsonPath('data.is_default', true);

        $this->assertDatabaseHas('customer_addresses', ['id' => $addr1Id, 'is_default' => false]);

        // Update address 1
        $this->putJson("/api/v1/customer/addresses/{$addr1Id}", [
            'label' => 'Parents Home',
            'address_line' => '14 Park Street, Kolkata',
        ])->assertOk()->assertJsonPath('data.label', 'Parents Home');

        // Customer 2 cannot modify, default, or delete Customer 1's address
        Sanctum::actingAs($cust2, ['customer']);
        $this->getJson('/api/v1/customer/addresses')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson("/api/v1/customer/addresses/{$addr1Id}", ['label' => 'Hack', 'address_line' => 'Hack Street 1'])->assertForbidden();
        $this->patchJson("/api/v1/customer/addresses/{$addr1Id}/default")->assertForbidden();
        $this->deleteJson("/api/v1/customer/addresses/{$addr1Id}")->assertForbidden();

        // Customer 1 deletes default address -> remaining address promoted
        Sanctum::actingAs($cust1, ['customer']);
        $this->deleteJson("/api/v1/customer/addresses/{$addr2Id}")->assertOk();
        $this->assertDatabaseHas('customer_addresses', ['id' => $addr1Id, 'is_default' => true]);
    }

    public function test_mistri_profile_kyc_upload_privacy_categories_skills_and_areas(): void
    {
        Storage::fake('local');

        $mistri1 = $this->makeMistri('20001');
        $mistri2 = $this->makeMistri('20002');

        $cat = ServiceCategory::create(['name' => 'Plumbing', 'slug' => 'plumbing', 'is_active' => true]);
        $skill = Skill::create(['service_category_id' => $cat->id, 'name' => 'Pipe Fitting', 'slug' => 'pipe-fitting', 'is_active' => true]);
        $city = City::create(['name' => 'Kolkata', 'slug' => 'kolkata', 'state' => 'West Bengal', 'is_active' => true]);
        $area = ServiceArea::create(['city_id' => $city->id, 'name' => 'Behala', 'slug' => 'behala', 'pincode' => '700034', 'is_active' => true]);

        Sanctum::actingAs($mistri1, ['mistri']);

        $this->putJson('/api/v1/mistri/profile', [
            'name' => 'Bikash Das',
            'bio' => '10 years plumbing experience',
            'experience_years' => 10,
            'is_available' => true,
        ])->assertOk()->assertJsonPath('data.name', 'Bikash Das');

        // Invalid KYC file rejected
        $this->postJson('/api/v1/mistri/kyc/documents', [
            'document_type' => 'aadhaar',
            'document_file' => UploadedFile::fake()->create('malware.exe', 100),
        ])->assertUnprocessable();

        // Valid KYC upload stored privately on local disk, disk & file_path hidden
        $upload = $this->postJson('/api/v1/mistri/kyc/documents', [
            'document_type' => 'aadhaar',
            'document_file' => UploadedFile::fake()->image('aadhaar.jpg', 800, 600),
            'document_number' => '123456789012',
        ])->assertStatus(201);

        $docId = (int) $upload->json('data.id');
        $this->assertArrayNotHasKey('disk', $upload->json('data'));
        $this->assertArrayNotHasKey('file_path', $upload->json('data'));

        $this->getJson('/api/v1/mistri/kyc')
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'pending')
            ->assertJsonCount(1, 'data.documents');

        // Own KYC document streams privately
        $this->get("/api/v1/mistri/kyc/documents/{$docId}")->assertOk();

        // Mistri 2 cannot view/stream Mistri 1's KYC document
        Sanctum::actingAs($mistri2, ['mistri']);
        $this->get("/api/v1/mistri/kyc/documents/{$docId}")->assertForbidden();

        // Categories, skills, and service areas updates
        Sanctum::actingAs($mistri1, ['mistri']);
        $this->putJson('/api/v1/mistri/categories-skills', [
            'category_ids' => [$cat->id],
            'skill_ids' => [$skill->id],
        ])->assertOk()->assertJsonCount(1, 'data.categories')->assertJsonCount(1, 'data.skills');

        $this->putJson('/api/v1/mistri/service-areas', [
            'service_area_ids' => [$area->id],
        ])->assertOk()->assertJsonCount(1, 'data');
    }
}
