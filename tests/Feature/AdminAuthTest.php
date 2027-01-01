<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_guest_can_view_admin_login_and_old_urls_return_404(): void
    {
        $this->get('/admin')->assertNotFound();
        $this->get('/admin/login')->assertNotFound();
        $this->post('/admin/login', [
            'email' => 'admin@example.test',
            'password' => 'Str0ng!Pass#99',
        ])->assertNotFound();

        $this->get('/md-control-center/login')
            ->assertOk()
            ->assertSee('Mistri Da Admin')
            ->assertDontSee('Register');

        $this->get('/md-control-center')->assertRedirect('/md-control-center/login');
        $this->get('/login')->assertOk();
        $this->get('/partner/login')->assertOk();
    }

    public function test_active_super_admin_admin_and_staff_can_login_and_regenerate_session(): void
    {
        foreach (['super_admin', 'admin', 'staff'] as $index => $role) {
            $user = User::create([
                'name' => ucfirst($role).' User',
                'email' => "{$role}@example.test",
                'password' => 'Str0ng!Pass#99',
                'status' => UserStatus::Active,
            ]);
            $user->assignRole($role);

            $this->get('/md-control-center/login')->assertOk();
            $beforeSessionId = session()->getId();

            $response = $this->post('/md-control-center/login', [
                'email' => "{$role}@example.test",
                'password' => 'Str0ng!Pass#99',
            ]);

            $response->assertRedirect('/md-control-center');
            $this->assertAuthenticatedAs($user, 'web');
            $this->assertNotSame($beforeSessionId, session()->getId());

            // Authenticated admin visiting /md-control-center/login is redirected to /md-control-center
            $this->get('/md-control-center/login')->assertRedirect('/md-control-center');
            $this->get('/md-control-center')->assertOk();

            // Logout invalidates session and regenerates CSRF token
            $beforeLogoutSessionId = session()->getId();
            $beforeToken = csrf_token();

            $this->post('/admin/logout')->assertRedirect('/md-control-center/login');
            $this->assertGuest('web');
            $this->assertNotSame($beforeLogoutSessionId, session()->getId());
            $this->assertNotSame($beforeToken, csrf_token());

            if ($index === 0) {
                $this->assertNotNull($user->fresh()->last_login_at);
            }
        }
    }

    public function test_invalid_password_is_rejected_with_generic_message(): void
    {
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.test',
            'password' => 'Correct!Pass1',
            'status' => UserStatus::Active,
        ]);
        $admin->assignRole('admin');

        $response = $this->from('/md-control-center/login')->post('/md-control-center/login', [
            'email' => 'admin@example.test',
            'password' => 'WrongPassword',
        ]);

        $response->assertRedirect('/md-control-center/login')
            ->assertSessionHasErrors([
                'email' => 'Invalid credentials or unauthorized account.',
            ]);
        $this->assertGuest('web');

        // Unknown email produces the exact same generic error
        $unknownResponse = $this->from('/md-control-center/login')->post('/md-control-center/login', [
            'email' => 'missing@example.test',
            'password' => 'WrongPassword',
        ]);

        $unknownResponse->assertRedirect('/md-control-center/login')
            ->assertSessionHasErrors([
                'email' => 'Invalid credentials or unauthorized account.',
            ]);
    }

    public function test_customer_mistri_and_inactive_admin_accounts_are_denied(): void
    {
        $customer = User::create([
            'name' => 'Customer Only',
            'email' => 'customer@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $customer->assignRole('customer');

        $mistri = User::create([
            'name' => 'Mistri Only',
            'email' => 'mistri@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Active,
        ]);
        $mistri->assignRole('mistri');

        $inactiveAdmin = User::create([
            'name' => 'Inactive Admin',
            'email' => 'inactive@example.test',
            'password' => 'Str0ng!Pass#99',
            'status' => UserStatus::Inactive,
        ]);
        $inactiveAdmin->assignRole('admin');

        foreach (['customer@example.test', 'mistri@example.test', 'inactive@example.test'] as $email) {
            $this->post('/md-control-center/login', [
                'email' => $email,
                'password' => 'Str0ng!Pass#99',
            ])->assertSessionHasErrors('email');
            $this->assertGuest('web');
        }

        // Middleware blocks customer/mistri/inactive even if authenticated on web guard
        $this->actingAs($customer, 'web')->get('/md-control-center')->assertForbidden();
        $this->actingAs($mistri, 'web')->get('/md-control-center')->assertForbidden();
        $this->actingAs($inactiveAdmin, 'web')->get('/md-control-center')->assertForbidden();
    }

    public function test_admin_login_rate_limiting_is_enforced(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/md-control-center/login', [
                'email' => 'ratelimit@example.test',
                'password' => 'WrongPass1!',
            ])->assertStatus(302);
        }

        $this->post('/md-control-center/login', [
            'email' => 'ratelimit@example.test',
            'password' => 'WrongPass1!',
        ])->assertStatus(429);
    }

    public function test_api_authentication_remains_unaffected(): void
    {
        $customer = User::create([
            'name' => 'Api Customer',
            'phone' => '+919899990001',
        ]);
        $customer->assignRole('customer');
        $token = $customer->createToken('flutter', ['customer'])->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id);
    }

    public function test_create_super_admin_artisan_command_validates_and_guards_duplicates(): void
    {
        $secret = 'Sup3r!Adm1n#2026';

        // Weak password is rejected
        $this->artisan('mistri:create-super-admin')
            ->expectsQuestion('Full name', 'Root Admin')
            ->expectsQuestion('Email address', 'root@example.test')
            ->expectsQuestion('Password (min 8 chars, mixed case, number, symbol)', 'weak')
            ->expectsQuestion('Confirm password', 'weak')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 0);

        // Valid creation succeeds without printing password
        $this->artisan('mistri:create-super-admin')
            ->expectsQuestion('Full name', 'Root Admin')
            ->expectsQuestion('Email address', 'root@example.test')
            ->expectsQuestion('Password (min 8 chars, mixed case, number, symbol)', $secret)
            ->expectsQuestion('Confirm password', $secret)
            ->doesntExpectOutput($secret)
            ->assertExitCode(0);

        $superAdmin = User::where('email', 'root@example.test')->firstOrFail();
        $this->assertTrue($superAdmin->hasRole('super_admin'));
        $this->assertSame(UserStatus::Active, $superAdmin->status);
        $this->assertTrue(Hash::check($secret, $superAdmin->password));

        // Second super_admin requires explicit confirmation; declining aborts cleanly
        $this->artisan('mistri:create-super-admin')
            ->expectsConfirmation('Do you deliberately want to create another super_admin account?', 'no')
            ->assertExitCode(1);

        $this->assertDatabaseCount('users', 1);
    }
}
