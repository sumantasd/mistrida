<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_guest_and_non_customer_cannot_access_customer_profile(): void
    {
        $this->get(route('customer.profile'))->assertRedirect(route('login'));

        $mistri = User::factory()->create(['status' => UserStatus::Active]);
        $mistri->assignRole('mistri');

        $this->actingAs($mistri)->get(route('customer.profile'))->assertForbidden();
    }

    public function test_authenticated_customer_profile_renders_identity_menus_and_logout(): void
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
            ->assertSee('My Bookings')
            ->assertSee('Saved Addresses')
            ->assertSee('Payment History')
            ->assertSee('Offers &amp; Coupons', false)
            ->assertSee('Help &amp; Support', false)
            ->assertSee(route('customer.dashboard'))
            ->assertSee(route('customer.addresses'))
            ->assertSee(route('customer.payments'))
            ->assertSee(route('website.offers'))
            ->assertSee(route('website.contact'))
            ->assertSee(route('logout'))
            ->assertSee('Sign Out');

        // Logout works cleanly
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
    }

    public function test_customer_profile_without_email_does_not_render_fake_email(): void
    {
        $customer = User::factory()->create([
            'name' => 'Amit Mondal',
            'phone' => '+919811122233',
            'email' => null,
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('customer.profile'))
            ->assertOk()
            ->assertSee('Amit Mondal')
            ->assertSee('+919811122233')
            ->assertDontSee('priya@example.com');
    }
}
