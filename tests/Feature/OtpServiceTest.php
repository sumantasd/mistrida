<?php

namespace Tests\Feature;

use App\Enums\AuthAuditStatus;
use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\AuthAuditLog;
use App\Models\OtpVerification;
use App\Services\Otp\Contracts\OtpProviderInterface;
use App\Services\Otp\DTOs\OtpDeliveryResult;
use App\Services\Otp\OtpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class OtpServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeCapturingProvider(?string &$capturedOtp, bool $shouldSucceed = true, bool $throwException = false): OtpProviderInterface
    {
        return new class($capturedOtp, $shouldSucceed, $throwException) implements OtpProviderInterface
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
                    throw new RuntimeException('Simulated network timeout');
                }

                if (! $this->shouldSucceed) {
                    return new OtpDeliveryResult(false, 'provider_rejected', null, 'Delivery failed');
                }

                return new OtpDeliveryResult(true, 'sent', 'ref-12345');
            }
        };
    }

    public function test_generates_six_digit_otp_and_stores_only_hash(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, $this->makeCapturingProvider($capturedOtp));

        $service = $this->app->make(OtpService::class);
        $record = $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);

        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $capturedOtp);
        $this->assertNotSame($capturedOtp, $record->otp_hash);
        $this->assertTrue(Hash::check((string) $capturedOtp, $record->otp_hash));
        $this->assertSame('sent', $record->provider_status);
        $this->assertSame('ref-12345', $record->provider_reference);
    }

    public function test_verifies_correct_otp_and_prevents_reuse(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, $this->makeCapturingProvider($capturedOtp));

        $service = $this->app->make(OtpService::class);
        $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);

        $verified = $service->verify('+919876543210', (string) $capturedOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
        $this->assertNotNull($verified->verified_at);
        $this->assertSame(1, $verified->attempts);

        $this->expectException(OtpVerificationException::class);
        $service->verify('+919876543210', (string) $capturedOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
    }

    public function test_rejects_incorrect_otp_and_enforces_max_attempts(): void
    {
        config(['otp.max_attempts' => 3]);

        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, $this->makeCapturingProvider($capturedOtp));

        $service = $this->app->make(OtpService::class);
        $record = $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);

        $wrongOtp = $capturedOtp === '000000' ? '999999' : '000000';

        for ($i = 1; $i <= 3; $i++) {
            try {
                $service->verify('+919876543210', $wrongOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
                $this->fail('Expected OtpVerificationException.');
            } catch (OtpVerificationException) {
                $this->assertSame($i, $record->fresh()->attempts);
            }
        }

        // Even the correct OTP must now be rejected because max_attempts is reached
        $this->expectException(OtpVerificationException::class);
        $this->expectExceptionMessage('Maximum OTP verification attempts exceeded.');
        $service->verify('+919876543210', (string) $capturedOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
    }

    public function test_rejects_expired_otp(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, $this->makeCapturingProvider($capturedOtp));

        $service = $this->app->make(OtpService::class);
        $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);

        $this->travel(6)->minutes();

        $this->expectException(OtpVerificationException::class);
        $service->verify('+919876543210', (string) $capturedOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
    }

    public function test_enforces_resend_cooldown_and_invalidates_previous_otp(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, $this->makeCapturingProvider($capturedOtp));

        $service = $this->app->make(OtpService::class);
        $firstRecord = $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);
        $firstOtp = (string) $capturedOtp;

        try {
            $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);
            $this->fail('Expected OtpCooldownException.');
        } catch (OtpCooldownException $e) {
            $this->assertGreaterThan(0, $e->retryAfterSeconds);
        }

        $this->travel(61)->seconds();

        $secondRecord = $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);
        $secondOtp = (string) $capturedOtp;

        $this->assertSame('superseded', $firstRecord->fresh()->provider_status);
        $this->assertNotSame($firstRecord->id, $secondRecord->id);

        if ($firstOtp !== $secondOtp) {
            try {
                $service->verify('+919876543210', $firstOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
                $this->fail('Old OTP should be rejected.');
            } catch (OtpVerificationException) {
                $this->assertTrue(true);
            }
        }

        $verified = $service->verify('+919876543210', $secondOtp, OtpChannel::WhatsApp, OtpPurpose::Login);
        $this->assertSame($secondRecord->id, $verified->id);
    }

    public function test_delivery_provider_failure_invalidates_otp_and_logs_audit(): void
    {
        $capturedOtp = null;
        $this->app->instance(OtpProviderInterface::class, $this->makeCapturingProvider($capturedOtp, shouldSucceed: false));

        $service = $this->app->make(OtpService::class);

        try {
            $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Login);
            $this->fail('Expected OtpDeliveryException.');
        } catch (OtpDeliveryException) {
            $latest = OtpVerification::latest('id')->first();
            $this->assertSame('provider_rejected', $latest->provider_status);
            $this->assertTrue($latest->expires_at->isPast());

            $audit = AuthAuditLog::where('event', 'otp_delivery_failed')->first();
            $this->assertNotNull($audit);
            $this->assertSame(AuthAuditStatus::Failed, $audit->status);
        }
    }

    public function test_development_provider_does_not_log_plaintext_otp_and_audits_are_masked(): void
    {
        Log::spy();

        $service = $this->app->make(OtpService::class);
        $record = $service->send('+919876543210', OtpChannel::WhatsApp, OtpPurpose::Register);

        $this->assertSame('dispatched_dev', $record->provider_status);
        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('debug');
        Log::shouldNotHaveReceived('warning');
        Log::shouldNotHaveReceived('error');

        $audit = AuthAuditLog::where('event', 'otp_sent')->first();
        $this->assertNotNull($audit);
        $this->assertSame('*********3210', $audit->identifier_masked);
        $this->assertStringNotContainsString('9876543210', json_encode($audit->toArray()));
    }
}
