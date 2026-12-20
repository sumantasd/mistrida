<?php

namespace App\Livewire\Partner;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
use App\Services\Otp\OtpService;
use App\Services\Partner\PartnerOnboardingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Livewire\Component;

class Login extends Component
{
    public string $phone = '';
    public string $password = '';
    public string $otp = '';
    public bool $remember = false;
    public bool $otpSent = false;
    public bool $showForgotPassword = false;
    public ?string $statusMessage = null;

    public function isOtpMandatory(): bool
    {
        return (bool) (app(SystemSettingsService::class)->getAuthOtpSettings()['otp_mandatory'] ?? false);
    }

    public function toggleForgotPassword(): void
    {
        $this->resetErrorBag();
        $this->showForgotPassword = ! $this->showForgotPassword;
    }

    public function loginWithPassword(PartnerOnboardingService $onboarding): void
    {
        $this->resetErrorBag();
        $this->statusMessage = null;

        if ($this->isOtpMandatory()) {
            $this->sendOtp(app(OtpService::class));

            return;
        }

        $this->validate([
            'phone' => ['required', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'password' => ['required', 'string', 'min:8'],
        ], [
            'phone.regex' => 'Please enter a valid 10-digit Indian mobile number.',
        ]);

        $normalized = $onboarding->normalizePhone($this->phone);
        $rateKey = 'partner-login:'.request()->ip().':'.$normalized;

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->addError('phone', "Too many login attempts. Please try again in {$seconds} seconds.");

            return;
        }

        $candidates = $onboarding->phoneCandidates($this->phone);

        // Strictly scope to Partner (`mistri`) accounts; never allow Admin or Customer accounts.
        $user = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'mistri'))
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', ['super_admin', 'admin', 'staff']))
            ->whereIn('phone', $candidates)
            ->first();

        if ($user === null || ! is_string($user->password) || $user->password === '' || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($rateKey, 60);
            $this->addError('phone', 'Invalid mobile number or password.');

            return;
        }

        if ($user->status !== UserStatus::Active) {
            RateLimiter::hit($rateKey, 60);
            $this->addError('phone', 'Your partner account is currently inactive. Please contact support.');

            return;
        }

        RateLimiter::clear($rateKey);

        Auth::guard('web')->login($user, $this->remember);
        $user->forceFill(['last_login_at' => now()])->save();

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectIntended(route('partner.landing'));
    }

    public function sendOtp(OtpService $otpService): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
        ]);

        $user = $this->findEligibleMistri($this->phone);

        if ($user === null) {
            $this->addError('phone', 'No active partner account found with this mobile number.');

            return;
        }

        try {
            $otpService->send(
                identifier: $user->phone,
                channel: OtpChannel::Sms,
                purpose: OtpPurpose::Login,
                userId: $user->id,
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            );
        } catch (OtpCooldownException $e) {
            $this->addError('phone', "Please wait {$e->retryAfterSeconds} seconds before requesting another OTP.");

            return;
        } catch (OtpDeliveryException) {
            $this->addError('phone', 'Unable to send OTP right now. Please try again shortly.');

            return;
        }

        $this->otpSent = true;
        $this->statusMessage = 'A 6-digit OTP has been sent to your registered mobile number.';
    }

    public function verifyOtp(OtpService $otpService): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'otp' => ['required', 'string', 'min:4', 'max:8'],
        ]);

        $user = $this->findEligibleMistri($this->phone);

        if ($user === null) {
            $this->addError('phone', 'No active partner account found with this mobile number.');

            return;
        }

        try {
            $otpService->verifyAndConsume(
                identifier: $user->phone,
                code: trim($this->otp),
                channel: OtpChannel::Sms,
                purpose: OtpPurpose::Login,
                onVerified: fn () => true,
            );
        } catch (OtpVerificationException $e) {
            $this->addError('otp', $e->getMessage());

            return;
        }

        Auth::guard('web')->login($user, true);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectIntended(route('partner.dashboard'));
    }

    private function findEligibleMistri(string $rawPhone): ?User
    {
        $candidates = app(PartnerOnboardingService::class)->phoneCandidates($rawPhone);

        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'mistri'))
            ->where('status', UserStatus::Active->value)
            ->whereIn('phone', $candidates)
            ->first();
    }

    public function render(): View
    {
        return view('livewire.partner.login', [
            'otpMandatory' => $this->isOtpMandatory(),
        ]);
    }
}
