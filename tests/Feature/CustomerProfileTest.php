<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Livewire\Customer\EditProfile;
use App\Models\CustomerProfile;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_guest_and_non_customer_cannot_access_customer_profile_or_edit(): void
    {
        $this->get(route('customer.profile'))->assertRedirect(route('login'));
        $this->get(route('customer.profile.edit'))->assertRedirect(route('login'));

        $mistri = User::factory()->create(['status' => UserStatus::Active]);
        $mistri->assignRole('mistri');

        $this->actingAs($mistri)->get(route('customer.profile'))->assertForbidden();
        $this->actingAs($mistri)->get(route('customer.profile.edit'))->assertForbidden();
    }

    public function test_authenticated_customer_profile_renders_identity_menus_edit_link_and_logout(): void
    {
        $customer = User::factory()->create([
            'name' => 'Priya Chatterjee',
            'phone' => '+919876543210',
            'email' => 'priya@example.com',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Priya Chatterjee')
            ->assertSee('+919876543210')
            ->assertSee('priya@example.com')
            ->assertSee('Edit Profile')
            ->assertSee(route('customer.profile.edit'))
            ->assertSee('My Bookings')
            ->assertSee('Saved Addresses')
            ->assertSee('Payment History')
            ->assertSee('Offers &amp; Coupons', false)
            ->assertSee('Help &amp; Support', false)
            ->assertSee(route('logout'))
            ->assertSee('Sign Out');

        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_customer_can_open_edit_profile_and_update_personal_and_address_details(): void
    {
        $customer = User::factory()->create([
            'name' => 'Amit Mondal',
            'phone' => '+919811122233',
            'email' => null,
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $otherCustomer = User::factory()->create([
            'name' => 'Other Customer',
            'phone' => '+919800000001',
            'status' => UserStatus::Active,
        ]);
        $otherCustomer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('customer.profile.edit'))
            ->assertOk()
            ->assertSee('Edit Profile')
            ->assertSee('Mobile number changes require OTP verification.')
            ->assertSee('Change Mobile: Coming Soon');

        Livewire::test(EditProfile::class)
            ->set('name', 'Amit Kumar Mondal')
            ->set('email', 'amit@example.com')
            ->set('phone', '+919999999999') // attempt to spoof phone
            ->set('gender', 'male')
            ->set('dob', '1994-05-12')
            ->set('alternate_phone', '9830011223')
            ->set('house_number', 'Flat 4B')
            ->set('street_area', 'Salt Lake Sector V')
            ->set('landmark', 'Near City Centre')
            ->set('city', 'Kolkata')
            ->set('state', 'West Bengal')
            ->set('pincode', '700091')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Your profile has been updated successfully.');

        $customer->refresh();
        $profile = CustomerProfile::where('user_id', $customer->id)->firstOrFail();

        $this->assertSame('Amit Kumar Mondal', $customer->name);
        $this->assertSame('amit@example.com', $customer->email);
        // Mobile number must NEVER change via normal profile update
        $this->assertSame('+919811122233', $customer->phone);
        $this->assertNull($customer->phone_verified_at);

        $this->assertSame('male', $profile->gender);
        $this->assertSame('1994-05-12', $profile->dob?->format('Y-m-d'));
        $this->assertSame('+919830011223', $profile->alternate_phone);
        $this->assertSame('Flat 4B', $profile->house_number);
        $this->assertSame('Salt Lake Sector V', $profile->street_area);
        $this->assertSame('Near City Centre', $profile->landmark);
        $this->assertSame('Kolkata', $profile->city);
        $this->assertSame('West Bengal', $profile->state);
        $this->assertSame('700091', $profile->pincode);

        // Other customer remains completely untouched
        $this->assertSame('Other Customer', $otherCustomer->fresh()->name);

        // Customer can clear optional email
        Livewire::test(EditProfile::class)
            ->set('email', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($customer->fresh()->email);

        // Updated name appears on My Profile
        $this->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Amit Kumar Mondal')
            ->assertDontSee('amit@example.com');
    }

    public function test_customer_can_upload_replace_and_remove_profile_photo(): void
    {
        $customer = User::factory()->create([
            'name' => 'Riya Sen',
            'phone' => '+919876512345',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $this->actingAs($customer);

        $firstPhoto = UploadedFile::fake()->image('avatar1.jpg', 900, 900);
        Livewire::test(EditProfile::class)
            ->set('photo', $firstPhoto)
            ->call('save')
            ->assertHasNoErrors();

        $customer->refresh();
        $firstPath = $customer->avatar_path;
        $this->assertNotNull($firstPath);
        $this->assertStringStartsWith('profiles/', $firstPath);
        $this->assertStringEndsWith('.webp', $firstPath);
        $this->assertStringNotContainsString('http://', $firstPath);
        Storage::disk('public')->assertExists($firstPath);

        // Profile page displays uploaded image
        $this->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('/storage/'.$firstPath);

        // Replace photo -> old photo is safely deleted
        $secondPhoto = UploadedFile::fake()->image('avatar2.png', 800, 800);
        Livewire::test(EditProfile::class)
            ->set('photo', $secondPhoto)
            ->call('save')
            ->assertHasNoErrors();

        $customer->refresh();
        $secondPath = $customer->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        // Remove photo -> file deleted and avatar_path set null
        Livewire::test(EditProfile::class)
            ->call('removeProfilePhoto')
            ->assertHasNoErrors();

        $this->assertNull($customer->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_invalid_or_oversized_profile_photo_is_rejected(): void
    {
        $customer = User::factory()->create([
            'name' => 'Test User',
            'phone' => '+919876511111',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $this->actingAs($customer);

        // Invalid MIME / non-image file
        $badFile = UploadedFile::fake()->create('script.svg', 10, 'image/svg+xml');
        Livewire::test(EditProfile::class)
            ->set('photo', $badFile)
            ->call('save')
            ->assertHasErrors(['photo']);

        // Oversized (> 5 MB)
        $oversized = UploadedFile::fake()->image('huge.jpg', 1000, 1000)->size(6000);
        Livewire::test(EditProfile::class)
            ->set('photo', $oversized)
            ->call('save')
            ->assertHasErrors(['photo']);

        $this->assertNull($customer->fresh()->avatar_path);
    }

    public function test_uploaded_customer_avatar_syncs_across_homepage_sidebar_desktop_header_and_respects_isolation(): void
    {
        $customer = User::factory()->create([
            'name' => 'Sumanta Das',
            'phone' => '+919876599999',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $otherCustomer = User::factory()->create([
            'name' => 'Other Person',
            'phone' => '+919876588888',
            'status' => UserStatus::Active,
        ]);
        $otherCustomer->assignRole('customer');

        // Guest sees universal profile emblem and guest greeting
        $this->get('/')
            ->assertOk()
            ->assertDontSee('Hello, Sumanta!')
            ->assertSee('mistriNavyBg');

        // Customer without uploaded avatar sees universal profile emblem and personal greeting
        $this->actingAs($customer)
            ->get('/')
            ->assertOk()
            ->assertSee('Hello, Sumanta!')
            ->assertSee('mistriNavyBg');

        // Upload avatar via EditProfile
        $firstPhoto = UploadedFile::fake()->image('sumanta1.jpg', 800, 800);
        Livewire::test(EditProfile::class)
            ->set('photo', $firstPhoto)
            ->call('save')
            ->assertHasNoErrors();

        $customer->refresh();
        $firstUrl = '/storage/'.$customer->avatar_path;

        // Same uploaded avatar appears on Homepage (greeting + sidebar + desktop header) & Profile
        $this->get('/')
            ->assertOk()
            ->assertSee('Hello, Sumanta!')
            ->assertSee($firstUrl)
            ->assertDontSee('http://localhost/storage/');

        $this->get(route('customer.profile'))
            ->assertOk()
            ->assertSee($firstUrl);

        // Other customer never sees Sumanta's avatar
        $this->actingAs($otherCustomer)
            ->get('/')
            ->assertOk()
            ->assertSee('Hello, Other!')
            ->assertDontSee($firstUrl);

        // Replace avatar for Sumanta -> homepage shows new image and not old image
        $this->actingAs($customer);
        $secondPhoto = UploadedFile::fake()->image('sumanta2.png', 800, 800);
        Livewire::test(EditProfile::class)
            ->set('photo', $secondPhoto)
            ->call('save')
            ->assertHasNoErrors();

        $customer->refresh();
        $secondUrl = '/storage/'.$customer->avatar_path;
        $this->assertNotSame($firstUrl, $secondUrl);

        $this->get('/')
            ->assertOk()
            ->assertSee($secondUrl)
            ->assertDontSee($firstUrl);

        // Remove avatar -> fallback restored
        Livewire::test(EditProfile::class)
            ->call('removeProfilePhoto')
            ->assertHasNoErrors();

        $this->get('/')
            ->assertOk()
            ->assertDontSee($secondUrl)
            ->assertSee('images/avatars/mistri-neutral.svg');
    }
}
