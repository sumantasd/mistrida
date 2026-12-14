<?php

namespace App\Livewire\Customer;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
use App\Services\Otp\OtpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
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

    public function isGoogleOAuthEnabled(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && Route::has('auth.google');
    }

    public function toggleForgotPassword(): void
    {
        $this->resetErrorBag();
        $this->showForgotPassword = ! $this->showForgotPassword;
    }

    public function loginWithPassword(): void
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

        $normalizedPhone = $this->normalizePhone($this->phone);
        $rateKey = 'customer-login:'.request()->ip().':'.$normalizedPhone;

        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->addError('phone', "Too many login attempts. Please try again in {$seconds} seconds.");

            return;
        }

        $user = $this->findCustomerByPhone($this->phone);

        if ($user === null || ! is_string($user->password) || $user->password === '' || ! Hash::check($this->password, $user->password)) {
            RateLimiter::hit($rateKey, 60);
            $this->addError('phone', 'Invalid mobile number or password.');

            return;
        }

        if ($user->status !== UserStatus::Active) {
            RateLimiter::hit($rateKey, 60);
            $this->addError('phone', 'Your account is currently inactive. Please contact support for assistance.');

            return;
        }

        RateLimiter::clear($rateKey);

        Auth::login($user, $this->remember);
        $user->forceFill(['last_login_at' => now()])->save();

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectIntended(route('customer.dashboard'));
    }

    public function sendOtp(OtpService $otpService): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
        ]);

        $user = $this->findEligibleCustomer($this->phone);

        if ($user === null) {
            $this->addError('phone', 'No active customer account found with this mobile number.');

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
        $this->statusMessage = 'A 6-digit OTP has been sent to your mobile number.';
    }

    public function verifyOtp(OtpService $otpService): void
    {
        $this->validate([
            'phone' => ['required', 'string', 'min:10', 'max:20'],
            'otp' => ['required', 'string', 'min:4', 'max:8'],
        ]);

        $user = $this->findEligibleCustomer($this->phone);

        if ($user === null) {
            $this->addError('phone', 'No active customer account found with this mobile number.');

            return;
        }

        try {
            $otpService->verifyAndConsume(
                identifier: $user->phone,
                code: trim($this->otp),
                channel: OtpChannel::Sms,
                purpose: OtpPurpose::Login,
                onVerified: static fn () => true,
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
            );
        } catch (OtpVerificationException $e) {
            $this->addError('otp', $e->getMessage() ?: 'Invalid or expired OTP.');

            return;
        }

        Auth::login($user, $this->remember);
        $user->forceFill(['last_login_at' => now()])->save();

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectIntended(route('customer.dashboard'));
    }

    public function resetOtpStep(): void
    {
        $this->otpSent = false;
        $this->otp = '';
        $this->statusMessage = null;
        $this->resetErrorBag();
    }

    protected function normalizePhone(string $rawPhone): string
    {
        $digits = preg_replace('/\D+/', '', trim($rawPhone)) ?? '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        return '+91'.$last10;
    }

    protected function phoneCandidates(string $rawPhone): array
    {
        $trimmed = trim($rawPhone);
        $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : $digits;

        return array_values(array_unique(array_filter([
            $trimmed,
            $digits,
            $last10,
            $last10 !== '' ? '+91'.$last10 : null,
            $last10 !== '' ? '91'.$last10 : null,
        ])));
    }

    protected function findCustomerByPhone(string $rawPhone): ?User
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'customer'))
            ->whereIn('phone', $this->phoneCandidates($rawPhone))
            ->first();
    }

    protected function findEligibleCustomer(string $rawPhone): ?User
    {
        return User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', 'customer'))
            ->where('status', UserStatus::Active->value)
            ->whereIn('phone', $this->phoneCandidates($rawPhone))
            ->first();
    }

    public function render(): View
    {
        return view('livewire.customer.login', [
            'otpMandatory' => $this->isOtpMandatory(),
            'googleOAuthEnabled' => $this->isGoogleOAuthEnabled(),
        ]);
    }
}
