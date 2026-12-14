<?php

namespace Tests\Feature;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Livewire\Customer\Login as CustomerLogin;
use App\Livewire\Customer\Register as CustomerRegister;
use App\Models\CustomerProfile;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_register_page_renders_for_guests(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Book Trusted')
            ->assertSee('in Minutes')
            ->assertSee('Create Your Mistri Da Account')
            ->assertSee('Create Account')
            ->assertDontSee('Continue with Google');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Customer Sign In')
            ->assertSee('Forgot Password?')
            ->assertDontSee('Continue with Google');
    }

    public function test_password_registration_login_security_and_rate_limiting(): void
    {
        // 1. Successful registration with password hashing & unverified phone
        Livewire::test(CustomerRegister::class)
            ->set('name', 'Suman Das')
            ->set('phone', '9876501234')
            ->set('email', 'suman@example.com')
            ->set('password', 'Secret123')
            ->set('password_confirmation', 'Secret123')
            ->call('registerWithPassword')
            ->assertRedirect(route('customer.dashboard'));

        $user = User::where('phone', '+919876501234')->firstOrFail();
        $this->assertSame('Suman Das', $user->name);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNull($user->phone_verified_at);
        $this->assertNotSame('Secret123', $user->password);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Secret123', $user->password));
        $this->assertTrue($user->hasRole('customer'));
        $this->assertTrue(CustomerProfile::where('user_id', $user->id)->exists());

        auth()->logout();

        // 2. Mobile-only login rejected (password required)
        Livewire::test(CustomerLogin::class)
            ->set('phone', '9876501234')
            ->call('loginWithPassword')
            ->assertHasErrors(['password']);
        $this->assertGuest();

        // 3. Invalid password rejected with generic error (no enumeration)
        Livewire::test(CustomerLogin::class)
            ->set('phone', '9876501234')
            ->set('password', 'WrongPass123')
            ->call('loginWithPassword')
            ->assertHasErrors(['phone']);
        $this->assertGuest();

        // 4. Valid mobile + password login with Remember Me
        $oldSessionId = session()->getId();
        Livewire::test(CustomerLogin::class)
            ->set('phone', '9876501234')
            ->set('password', 'Secret123')
            ->set('remember', true)
            ->call('loginWithPassword')
            ->assertRedirect(route('customer.dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSessionId, session()->getId());
        $this->assertNotNull($user->fresh()->remember_token);

        auth()->logout();

        // 5. Inactive account rejected
        $user->forceFill(['status' => UserStatus::Suspended])->save();
        Livewire::test(CustomerLogin::class)
            ->set('phone', '9876501234')
            ->set('password', 'Secret123')
            ->call('loginWithPassword')
            ->assertHasErrors(['phone']);
        $this->assertGuest();

        // 6. Rate limiting after repeated invalid attempts
        $user->forceFill(['status' => UserStatus::Active])->save();
        for ($i = 0; $i < 5; $i++) {
            Livewire::test(CustomerLogin::class)
                ->set('phone', '9876501234')
                ->set('password', 'WrongPass123')
                ->call('loginWithPassword');
        }
        Livewire::test(CustomerLogin::class)
            ->set('phone', '9876501234')
            ->set('password', 'Secret123')
            ->call('loginWithPassword')
            ->assertHasErrors(['phone']);
        $this->assertGuest();
    }

    public function test_forgot_password_panel_does_not_reset_by_mobile_alone(): void
    {
        Livewire::test(CustomerLogin::class)
            ->call('toggleForgotPassword')
            ->assertSet('showForgotPassword', true)
            ->assertSee('Password Recovery')
            ->assertSee(route('website.contact'));
    }

    public function test_customer_can_register_via_otp_and_account_activates_only_after_verification(): void
    {
        SystemSetting::updateOrCreate(
            ['group' => 'auth_otp', 'key' => 'otp_mandatory'],
            ['value' => '1', 'type' => 'boolean']
        );
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, new class($capturedOtp) implements OtpProviderInterface
        {
            public function __construct(private ?string &$captured) {}

            public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
            {
                $this->captured = $otp;

                return new OtpDeliveryResult(true, 'sent', 'reg-msg-1');
            }
        });

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Ananya Roy')
            ->set('phone', '9876543210')
            ->set('email', 'ananya@example.com')
            ->call('sendOtp')
            ->assertSet('otpSent', true)
            ->assertHasNoErrors();

        $this->assertNotNull($capturedOtp);
        $this->assertDatabaseMissing('users', ['phone' => '+919876543210']);

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Ananya Roy')
            ->set('phone', '9876543210')
            ->set('email', 'ananya@example.com')
            ->set('otpSent', true)
            ->set('otp', (string) $capturedOtp)
            ->call('verifyAndRegister')
            ->assertRedirect(route('customer.dashboard'));

        $user = User::where('phone', '+919876543210')->firstOrFail();
        $this->assertSame('Ananya Roy', $user->name);
        $this->assertSame('ananya@example.com', $user->email);
        $this->assertSame(UserStatus::Active, $user->status);
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue($user->hasRole('customer'));
        $this->assertTrue(CustomerProfile::where('user_id', $user->id)->exists());
        $this->assertAuthenticatedAs($user);
    }

    public function test_duplicate_mobile_registration_is_rejected(): void
    {
        $existing = User::create([
            'name' => 'Existing User',
            'phone' => '+919830011223',
            'password' => bcrypt('secret123'),
            'status' => UserStatus::Active,
        ]);
        $existing->assignRole('customer');

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Duplicate Person')
            ->set('phone', '9830011223')
            ->call('sendOtp')
            ->assertHasErrors(['phone'])
            ->assertSet('otpSent', false);
    }

    public function test_invalid_otp_does_not_create_customer_account(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, new class($capturedOtp) implements OtpProviderInterface
        {
            public function __construct(private ?string &$captured) {}

            public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
            {
                $this->captured = $otp;

                return new OtpDeliveryResult(true, 'sent', 'reg-msg-2');
            }
        });

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Test User')
            ->set('phone', '9830044556')
            ->call('sendOtp')
            ->assertSet('otpSent', true)
            ->set('otp', '000000')
            ->call('verifyAndRegister')
            ->assertHasErrors(['otp']);

        $this->assertDatabaseMissing('users', ['phone' => '+919830044556']);
        $this->assertGuest();
    }

    public function test_resend_cooldown_and_rate_limiting_are_enforced(): void
    {
        $this->app->instance(OtpProviderInterface::class, new class implements OtpProviderInterface
        {
            public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
            {
                return new OtpDeliveryResult(true, 'sent', 'reg-msg-3');
            }
        });

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Cooldown User')
            ->set('phone', '9830077889')
            ->call('sendOtp')
            ->assertSet('otpSent', true)
            ->call('resendOtp')
            ->assertHasErrors(['phone']);

        $rateKey = 'customer-register-otp:127.0.0.1:+919830099001';
        for ($i = 0; $i < 5; $i++) {
            RateLimiter::hit($rateKey, 60);
        }

        Livewire::test(CustomerRegister::class)
            ->set('name', 'Rate Limited')
            ->set('phone', '9830099001')
            ->call('sendOtp')
            ->assertHasErrors(['phone'])
            ->assertSet('otpSent', false);
    }
}
