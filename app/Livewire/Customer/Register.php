<?php

namespace App\Livewire\Customer;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\CustomerProfile;
use App\Models\User;
use App\Services\Admin\SystemSettingsService;
use App\Services\Auth\AuthService;
use App\Services\Otp\OtpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class Register extends Component
{
    public string $name = '';
    public string $phone = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public string $otp = '';
    public bool $otpSent = false;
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

    public function registerWithPassword(): void
    {
        $this->resetErrorBag();
        $this->statusMessage = null;

        if ($this->isOtpMandatory()) {
            $this->sendOtp(app(OtpService::class));

            return;
        }

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'phone.regex' => 'Please enter a valid 10-digit Indian mobile number.',
        ]);

        $normalizedPhone = $this->normalizePhone($this->phone);

        if ($this->phoneAlreadyExists($normalizedPhone)) {
            $this->addError('phone', 'An account with this mobile number already exists. Please sign in instead.');

            return;
        }

        $user = DB::transaction(function () use ($normalizedPhone): User {
            $user = User::create([
                'name' => trim($this->name),
                'phone' => $normalizedPhone,
                'email' => trim($this->email) !== '' ? strtolower(trim($this->email)) : null,
                'password' => Hash::make($this->password),
                'status' => UserStatus::Active,
                'phone_verified_at' => null,
            ]);

            $user->assignRole('customer');

            CustomerProfile::firstOrCreate(
                ['user_id' => $user->id],
                ['preferred_language' => 'en']
            );

            return $user;
        });

        Auth::login($user, true);
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $this->redirectIntended(route('customer.dashboard'));
    }

    public function sendOtp(OtpService $otpService): void
    {
        $this->resetErrorBag();
        $this->statusMessage = null;

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:160', 'unique:users,email'],
        ], [
            'phone.regex' => 'Please enter a valid 10-digit Indian mobile number.',
        ]);

        $normalizedPhone = $this->normalizePhone($this->phone);

        if ($this->phoneAlreadyExists($normalizedPhone)) {
            $this->addError('phone', 'An account with this mobile number already exists. Please sign in instead.');

            return;
        }

        $rateKey = 'customer-register-otp:'.request()->ip().':'.$normalizedPhone;
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            $seconds = RateLimiter::availableIn($rateKey);
            $this->addError('phone', "Too many OTP requests. Please try again in {$seconds} seconds.");

            return;
        }
        RateLimiter::hit($rateKey, 60);

        try {
            $otpService->send(
                identifier: $normalizedPhone,
                channel: OtpChannel::Sms,
                purpose: OtpPurpose::Register,
                userId: null,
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
        $this->statusMessage = 'A 6-digit verification OTP has been sent to your mobile number.';
    }

    public function resendOtp(OtpService $otpService): void
    {
        $this->sendOtp($otpService);
    }

    public function verifyAndRegister(AuthService $authService): void
    {
        $this->resetErrorBag();

        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?91[\s-]?)?[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:160', 'unique:users,email'],
            'otp' => ['required', 'string', 'min:4', 'max:8'],
        ]);

        $normalizedPhone = $this->normalizePhone($this->phone);

        if ($this->phoneAlreadyExists($normalizedPhone)) {
            $this->addError('phone', 'An account with this mobile number already exists. Please sign in instead.');

            return;
        }

        try {
            $attributes = [
                'name' => trim($this->name),
                'email' => trim($this->email) !== '' ? strtolower(trim($this->email)) : null,
            ];
            if ($this->password !== '') {
                $attributes['password'] = $this->password;
            }

            $result = $authService->registerCustomer(
                phone: $normalizedPhone,
                otp: trim($this->otp),
                channel: OtpChannel::Sms,
                attributes: $attributes,
                deviceName: 'web-session',
                ipAddress: request()->ip(),
                userAgent: request()->userAgent(),
                issueToken: false,
            );
        } catch (ConflictHttpException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        } catch (OtpVerificationException $e) {
            $this->addError('otp', $e->getMessage() ?: 'Invalid or expired OTP.');

            return;
        }

        Auth::login($result['user'], true);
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

    protected function phoneAlreadyExists(string $normalizedPhone): bool
    {
        $last10 = substr($normalizedPhone, -10);

        return User::withTrashed()
            ->whereIn('phone', array_unique([$normalizedPhone, $last10, '91'.$last10]))
            ->exists();
    }

    public function render(): View
    {
        return view('livewire.customer.register', [
            'otpMandatory' => $this->isOtpMandatory(),
            'googleOAuthEnabled' => $this->isGoogleOAuthEnabled(),
        ]);
    }
}
