<?php

namespace Tests\Feature;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\CustomerProfile;
use App\Models\MistriProfile;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use App\Services\Auth\AuthService;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use App\Services\Otp\OtpService;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class AuthSecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);

        DB::table('system_settings')->insert([
            ['group' => 'auth_otp', 'key' => 'otp_enabled', 'value' => '1', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
            ['group' => 'auth_otp', 'key' => 'whatsapp_otp_enabled', 'value' => '1', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function bindFakeProvider(?string &$capturedOtp): void
    {
        $this->app->instance(
            OtpProviderInterface::class,
            new class($capturedOtp) implements OtpProviderInterface
            {
                public function __construct(private mixed &$capturedOtp) {}

                public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
                {
                    $this->capturedOtp = $otp;

                    return new OtpDeliveryResult(true, 'sent', 'fake-reg-ref');
                }
            }
        );
    }

    public function test_otp_is_restored_unconsumed_if_customer_registration_fails_after_otp_verification(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $otpService = $this->app->make(OtpService::class);
        $otpRecord = $otpService->send('+919877770001', OtpChannel::WhatsApp, OtpPurpose::Register);

        CustomerProfile::creating(function () {
            throw new RuntimeException('Simulated profile write failure');
        });

        try {
            $this->app->make(AuthService::class)->registerCustomer(
                phone: '+919877770001',
                otp: (string) $capturedOtp,
                channel: OtpChannel::WhatsApp,
                attributes: ['name' => 'Rollback Customer'],
            );
            $this->fail('Expected RuntimeException to be thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated profile write failure', $e->getMessage());
        } finally {
            CustomerProfile::flushEventListeners();
        }

        $this->assertNull($otpRecord->fresh()->verified_at);
        $this->assertDatabaseMissing('users', ['phone' => '+919877770001']);
        $this->assertDatabaseCount('customer_profiles', 0);

        // OTP can now succeed once the transient error is resolved
        $result = $this->app->make(AuthService::class)->registerCustomer(
            phone: '+919877770001',
            otp: (string) $capturedOtp,
            channel: OtpChannel::WhatsApp,
            attributes: ['name' => 'Recovered Customer'],
        );

        $this->assertNotNull($otpRecord->fresh()->verified_at);
        $this->assertSame('Recovered Customer', $result['user']->name);
    }

    public function test_otp_is_restored_unconsumed_if_mistri_registration_fails_after_otp_verification(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $otpService = $this->app->make(OtpService::class);
        $otpRecord = $otpService->send('+919877770002', OtpChannel::WhatsApp, OtpPurpose::Register);

        MistriProfile::creating(function () {
            throw new RuntimeException('Simulated mistri profile write failure');
        });

        try {
            $this->app->make(AuthService::class)->registerMistri(
                phone: '+919877770002',
                otp: (string) $capturedOtp,
                channel: OtpChannel::WhatsApp,
                attributes: ['name' => 'Rollback Mistri'],
            );
            $this->fail('Expected RuntimeException to be thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Simulated mistri profile write failure', $e->getMessage());
        } finally {
            MistriProfile::flushEventListeners();
        }

        $this->assertNull($otpRecord->fresh()->verified_at);
        $this->assertDatabaseMissing('users', ['phone' => '+919877770002']);
        $this->assertDatabaseCount('mistri_profiles', 0);
    }

    public function test_invalid_otp_attempts_persist_and_consumed_otp_cannot_be_reused(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $otpService = $this->app->make(OtpService::class);
        $record = $otpService->send('+919877770003', OtpChannel::WhatsApp, OtpPurpose::Register);
        $wrongOtp = $capturedOtp === '000000' ? '999999' : '000000';

        try {
            $this->app->make(AuthService::class)->registerCustomer(
                phone: '+919877770003',
                otp: $wrongOtp,
                channel: OtpChannel::WhatsApp,
                attributes: ['name' => 'Attempt User'],
            );
            $this->fail('Expected OtpVerificationException.');
        } catch (OtpVerificationException) {
            $this->assertSame(1, $record->fresh()->attempts);
            $this->assertNull($record->fresh()->verified_at);
        }

        // Now succeed
        $this->app->make(AuthService::class)->registerCustomer(
            phone: '+919877770003',
            otp: (string) $capturedOtp,
            channel: OtpChannel::WhatsApp,
            attributes: ['name' => 'Attempt User'],
        );

        // Consumed OTP cannot be reused
        $this->expectException(OtpVerificationException::class);
        $otpService->verify('+919877770003', (string) $capturedOtp, OtpChannel::WhatsApp, OtpPurpose::Register);
    }

    public function test_exact_sanctum_token_abilities_isolate_single_and_multi_role_users(): void
    {
        Route::middleware(['auth:sanctum', 'ability:customer', 'role:customer'])
            ->get('/api/v1/customer/_probe', fn () => response()->json(['scope' => 'customer']));

        Route::middleware(['auth:sanctum', 'ability:mistri', 'role:mistri'])
            ->get('/api/v1/mistri/_probe', fn () => response()->json(['scope' => 'mistri']));

        $customer = User::create(['name' => 'Single Customer', 'phone' => '+919877770004']);
        $customer->assignRole('customer');
        CustomerProfile::create(['user_id' => $customer->id]);
        $customerToken = $customer->createToken('c-app', ['customer'])->plainTextToken;

        $mistri = User::create(['name' => 'Single Mistri', 'phone' => '+919877770005']);
        $mistri->assignRole('mistri');
        MistriProfile::create(['user_id' => $mistri->id, 'provider_code' => 'MST-SINGLE01']);
        $mistriToken = $mistri->createToken('m-app', ['mistri'])->plainTextToken;

        // Multi-role user with both customer & mistri roles and profiles
        $multiUser = User::create(['name' => 'Multi Role', 'phone' => '+919877770006']);
        $multiUser->assignRole(['customer', 'mistri']);
        CustomerProfile::create(['user_id' => $multiUser->id]);
        MistriProfile::create(['user_id' => $multiUser->id, 'provider_code' => 'MST-MULTI001']);
        $multiCustomerToken = $multiUser->createToken('c-app', ['customer'])->plainTextToken;
        $multiMistriToken = $multiUser->createToken('m-app', ['mistri'])->plainTextToken;

        // Single-role isolation
        $this->withToken($customerToken)->getJson('/api/v1/customer/_probe')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($customerToken)->getJson('/api/v1/mistri/_probe')->assertForbidden();
        $this->app['auth']->forgetGuards();

        $this->withToken($mistriToken)->getJson('/api/v1/mistri/_probe')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($mistriToken)->getJson('/api/v1/customer/_probe')->assertForbidden();
        $this->app['auth']->forgetGuards();

        // Multi-role user token isolation
        $this->withToken($multiCustomerToken)->getJson('/api/v1/customer/_probe')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($multiCustomerToken)->getJson('/api/v1/mistri/_probe')->assertForbidden();
        $this->app['auth']->forgetGuards();

        $this->withToken($multiMistriToken)->getJson('/api/v1/mistri/_probe')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($multiMistriToken)->getJson('/api/v1/customer/_probe')->assertForbidden();
    }

    public function test_suspended_and_inactive_accounts_cannot_log_in(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $suspended = User::create([
            'name' => 'Suspended User',
            'phone' => '+919877770007',
            'status' => UserStatus::Suspended,
        ]);
        $suspended->assignRole('customer');
        CustomerProfile::create(['user_id' => $suspended->id]);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919877770007',
            'purpose' => 'login',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login/customer', [
            'phone' => '+919877770007',
            'otp' => (string) $capturedOtp,
        ])->assertForbidden();

        $inactive = User::create([
            'name' => 'Inactive Mistri',
            'phone' => '+919877770008',
            'status' => UserStatus::Inactive,
        ]);
        $inactive->assignRole('mistri');
        MistriProfile::create(['user_id' => $inactive->id, 'provider_code' => 'MST-INACT001']);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919877770008',
            'purpose' => 'login',
        ])->assertOk();

        $this->postJson('/api/v1/auth/login/mistri', [
            'phone' => '+919877770008',
            'otp' => (string) $capturedOtp,
        ])->assertForbidden();
    }

    public function test_mistri_provider_code_collision_retries_and_succeeds(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $existingUser = User::create(['name' => 'Existing Mistri', 'phone' => '+919877770009']);
        $existingUser->assignRole('mistri');
        MistriProfile::create(['user_id' => $existingUser->id, 'provider_code' => 'MST-COLLIDE1']);

        $otpService = $this->app->make(OtpService::class);
        $otpService->send('+919877770010', OtpChannel::WhatsApp, OtpPurpose::Register);

        $customAuthService = new class($otpService, $this->app->make(AuthAuditService::class)) extends AuthService
        {
            private int $calls = 0;

            protected function generateProviderCode(): string
            {
                $this->calls++;

                return $this->calls === 1 ? 'MST-COLLIDE1' : 'MST-UNIQUE02';
            }
        };

        $result = $customAuthService->registerMistri(
            phone: '+919877770010',
            otp: (string) $capturedOtp,
            channel: OtpChannel::WhatsApp,
            attributes: ['name' => 'Retry Mistri'],
        );

        $this->assertSame('MST-UNIQUE02', $result['profile']->provider_code);
        $this->assertDatabaseHas('mistri_profiles', ['provider_code' => 'MST-UNIQUE02']);
    }
}
