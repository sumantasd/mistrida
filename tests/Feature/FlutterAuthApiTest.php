<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FlutterAuthApiTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;
    private User $mistri;
    private User $suspendedCustomer;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('super_admin', 'web');
        Role::findOrCreate('customer', 'web');
        Role::findOrCreate('mistri', 'web');

        $this->customer = User::factory()->create([
            'name' => 'Test Customer',
            'phone' => '+919800001001',
            'email' => 'cust@mistrida.test',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->customer->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->customer->id]);

        $this->mistri = User::factory()->create([
            'name' => 'Test Mistri',
            'phone' => '+919800001002',
            'email' => 'mistri@mistrida.test',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->mistri->assignRole('mistri');
        MistriProfile::query()->create([
            'user_id' => $this->mistri->id,
            'provider_code' => 'MST-AUTH01',
            'application_status' => 'approved',
            'verification_status' => 'verified',
            'is_available' => true,
        ]);

        $this->suspendedCustomer = User::factory()->create([
            'name' => 'Suspended Customer',
            'phone' => '+919800001003',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Suspended,
        ]);
        $this->suspendedCustomer->assignRole('customer');
        CustomerProfile::query()->create(['user_id' => $this->suspendedCustomer->id]);

        $this->admin = User::factory()->create([
            'name' => 'Admin User',
            'phone' => '+919800001004',
            'password' => Hash::make('Secret@123'),
            'status' => UserStatus::Active,
        ]);
        $this->admin->assignRole('super_admin');
    }

    public function test_customer_and_mistri_password_login_and_role_isolation(): void
    {
        // Customer login with 10-digit phone normalizes to +91
        $custResp = $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '9800001001',
            'password' => 'Secret@123',
            'device_name' => 'flutter-pixel',
        ])->assertOk()->assertJsonPath('success', true);

        $custToken = $custResp->json('data.token');
        $this->assertNotEmpty($custToken);

        // Customer token can access customer API, blocked from mistri API
        $this->withToken($custToken)->getJson('/api/v1/customer/profile')->assertOk();
        $this->withToken($custToken)->getJson('/api/v1/mistri/kyc')->assertForbidden();

        // Mistri login
        $mistriResp = $this->postJson('/api/v1/auth/login/mistri/password', [
            'phone' => '+919800001002',
            'password' => 'Secret@123',
            'device_name' => 'flutter-partner',
        ])->assertOk()->assertJsonPath('success', true);

        $mistriToken = $mistriResp->json('data.token');
        $this->assertNotEmpty($mistriToken);

        $this->app['auth']->forgetGuards();

        // Mistri token can access mistri API, blocked from customer API
        $this->withToken($mistriToken)->getJson('/api/v1/mistri/kyc')->assertOk();
        $this->withToken($mistriToken)->getJson('/api/v1/customer/profile')->assertForbidden();

        // Cross-role and admin login blocked
        $this->postJson('/api/v1/auth/login/mistri/password', [
            'phone' => '+919800001001',
            'password' => 'Secret@123',
        ])->assertForbidden();

        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001004',
            'password' => 'Secret@123',
        ])->assertForbidden();
    }

    public function test_invalid_password_inactive_account_and_logout_revocation(): void
    {
        // Wrong password
        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001001',
            'password' => 'WrongPass@1',
        ])->assertStatus(401)->assertJsonPath('success', false);

        // Suspended account
        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001003',
            'password' => 'Secret@123',
        ])->assertForbidden();

        // Login -> Logout revokes token
        $login = $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001001',
            'password' => 'Secret@123',
        ])->assertOk();

        $token = $login->json('data.token');
        $this->withToken($token)->getJson('/api/v1/user')->assertOk();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_forgot_and_reset_password_flow_revokes_existing_tokens(): void
    {
        Notification::fake();

        // Issue existing token first
        $oldToken = $this->customer->createToken('old-device', ['customer'])->plainTextToken;

        // Generic success for unknown phone (no enumeration)
        $this->postJson('/api/v1/auth/forgot-password', [
            'phone' => '+919899999999',
            'role' => 'customer',
        ])->assertOk()->assertJsonPath('success', true);

        // Request reset for real customer
        $this->postJson('/api/v1/auth/forgot-password', [
            'phone' => '9800001001',
            'role' => 'customer',
        ])->assertOk()->assertJsonPath('success', true);

        $capturedToken = null;
        Notification::assertSentTo($this->customer, ResetPasswordNotification::class, function ($notification) use (&$capturedToken) {
            $capturedToken = $notification->token;
            return is_string($capturedToken) && strlen($capturedToken) >= 16;
        });

        // Invalid token rejected
        $this->postJson('/api/v1/auth/reset-password', [
            'phone' => '+919800001001',
            'token' => Str::random(64),
            'password' => 'NewSecret@123',
            'password_confirmation' => 'NewSecret@123',
            'role' => 'customer',
        ])->assertStatus(422);

        // Expired token rejected
        DB::table('password_reset_tokens')
            ->where('email', '+919800001001')
            ->update(['created_at' => now()->subMinutes(20)]);

        $this->postJson('/api/v1/auth/reset-password', [
            'phone' => '+919800001001',
            'token' => $capturedToken,
            'password' => 'NewSecret@123',
            'password_confirmation' => 'NewSecret@123',
            'role' => 'customer',
        ])->assertStatus(422);

        // Re-request & complete valid reset
        $this->postJson('/api/v1/auth/forgot-password', [
            'phone' => '+919800001001',
            'role' => 'customer',
        ])->assertOk();

        Notification::assertSentTo($this->customer, ResetPasswordNotification::class, function ($notification) use (&$capturedToken) {
            $capturedToken = $notification->token;
            return true;
        });

        $this->postJson('/api/v1/auth/reset-password', [
            'phone' => '+919800001001',
            'token' => $capturedToken,
            'password' => 'NewSecret@123',
            'password_confirmation' => 'NewSecret@123',
            'role' => 'customer',
        ])->assertOk()->assertJsonPath('success', true);

        // Old token revoked
        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken)->getJson('/api/v1/user')->assertUnauthorized();

        // New password works, old password fails
        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001001',
            'password' => 'Secret@123',
        ])->assertStatus(401);

        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001001',
            'password' => 'NewSecret@123',
        ])->assertOk();
    }

    public function test_password_login_rate_limiting_is_enforced(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login/customer/password', [
                'phone' => '+919800001001',
                'password' => 'WrongPass@1',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login/customer/password', [
            'phone' => '+919800001001',
            'password' => 'WrongPass@1',
        ])->assertStatus(429);
    }
}
