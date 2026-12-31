<?php

namespace Tests\Feature;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Models\AuthAuditLog;
use App\Models\User;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class OtpApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('system_settings')->insert([
            ['group' => 'auth_otp', 'key' => 'otp_enabled', 'value' => '1', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
            ['group' => 'auth_otp', 'key' => 'whatsapp_otp_enabled', 'value' => '1', 'is_public' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function bindFakeProvider(?string &$capturedOtp, bool $shouldSucceed = true, bool $throwException = false): void
    {
        $this->app->instance(
            OtpProviderInterface::class,
            new class($capturedOtp, $shouldSucceed, $throwException) implements OtpProviderInterface
            {
                public function __construct(
                    private mixed &$capturedOtp,
                    private readonly bool $shouldSucceed,
                    private readonly bool $throwException,
                ) {}

                public function send(string $identifier, string $otp, OtpChannel $channel, OtpPurpose $purpose): OtpDeliveryResult
                {
                    $this->capturedOtp = $otp;

                    if ($this->throwException) {
                        throw new RuntimeException('Internal Fast2SMS secret error');
                    }

                    if (! $this->shouldSucceed) {
                        return new OtpDeliveryResult(false, 'provider_rejected', null, 'Internal gateway key rejected');
                    }

                    return new OtpDeliveryResult(true, 'sent', 'fake-ref-1');
                }
            }
        );
    }

    public function test_otp_request_and_verify_succeed_without_exposing_otp_or_creating_user(): void
    {
        Log::spy();
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $requestResponse = $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '9876543210',
            'purpose' => 'login',
        ]);

        $requestResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.channel', 'whatsapp')
            ->assertJsonPath('data.purpose', 'login')
            ->assertJsonMissing(['otp' => $capturedOtp])
            ->assertJsonMissingPath('data.otp')
            ->assertJsonMissingPath('data.otp_hash');

        $this->assertStringNotContainsString((string) $capturedOtp, $requestResponse->getContent());

        $verifyResponse = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '+919876543210',
            'purpose' => 'login',
            'otp' => (string) $capturedOtp,
        ]);

        $verifyResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.verified', true)
            ->assertJsonMissingPath('data.token')
            ->assertJsonMissingPath('data.otp');

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');

        $auditPayloads = AuthAuditLog::all()->toJson();
        $this->assertStringNotContainsString((string) $capturedOtp, $auditPayloads);
    }

    public function test_wrong_and_expired_otp_return_generic_422_error(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'login',
        ])->assertOk();

        $wrongOtp = $capturedOtp === '000000' ? '999999' : '000000';

        $wrongResp = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '+919876543210',
            'purpose' => 'login',
            'otp' => $wrongOtp,
        ]);

        $wrongResp->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid or expired OTP.');

        $this->travel(6)->minutes();

        $expiredResp = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => '+919876543210',
            'purpose' => 'login',
            'otp' => (string) $capturedOtp,
        ]);

        $expiredResp->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Invalid or expired OTP.');

        $this->assertSame($wrongResp->json('message'), $expiredResp->json('message'));
    }

    public function test_resend_cooldown_and_http_rate_limiting_are_enforced(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'login',
        ])->assertOk();

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'login',
        ])->assertStatus(429)
            ->assertJsonPath('success', false);

        // Exhaust HTTP per-minute rate limiter (5 requests per minute per IP+phone)
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/otp/request', [
                'phone' => '+919876543219',
                'purpose' => 'login',
            ]);
        }

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543219',
            'purpose' => 'login',
        ])->assertStatus(429);
    }

    public function test_invalid_phone_purpose_and_channel_are_rejected(): void
    {
        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '12345',
            'purpose' => 'login',
        ])->assertStatus(422)->assertJsonValidationErrors('phone');

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'invalid_purpose',
        ])->assertStatus(422)->assertJsonValidationErrors('purpose');

        $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'login',
            'channel' => 'telegram',
        ])->assertStatus(422)->assertJsonValidationErrors('channel');
    }

    public function test_generic_response_prevents_account_enumeration(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp);

        User::create([
            'name' => 'Existing User',
            'phone' => '+919811111111',
        ]);

        $existingResp = $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919811111111',
            'purpose' => 'login',
        ])->assertOk();

        $nonExistingResp = $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919822222222',
            'purpose' => 'login',
        ])->assertOk();

        $this->assertSame($existingResp->json('message'), $nonExistingResp->json('message'));
    }

    public function test_delivery_provider_failure_returns_generic_503_without_internal_details(): void
    {
        $capturedOtp = null;
        $this->bindFakeProvider($capturedOtp, shouldSucceed: false, throwException: true);

        $response = $this->postJson('/api/v1/auth/otp/request', [
            'phone' => '+919876543210',
            'purpose' => 'login',
        ]);

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Unable to deliver OTP at this time. Please try again later.');

        $this->assertStringNotContainsString('Fast2SMS', $response->getContent());
    }

    public function test_existing_authenticated_user_endpoint_remains_functional(): void
    {
        $user = User::create([
            'name' => 'Token User',
            'phone' => '+919855555555',
        ]);

        $token = $user->createToken('flutter-test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }
}
