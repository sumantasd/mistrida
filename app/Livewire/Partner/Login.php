<?php

namespace App\Livewire\Partner;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use App\Enums\UserStatus;
use App\Exceptions\Otp\OtpCooldownException;
use App\Exceptions\Otp\OtpDeliveryException;
use App\Exceptions\Otp\OtpVerificationException;
use App\Models\User;
use App\Services\Otp\OtpService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Login extends Component
{
    public string $phone = '';
    public string $otp = '';
    public bool $otpSent = false;
    public ?string $statusMessage = null;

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
        $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
        $trimmed = trim($rawPhone);

        return User::query()
            ->where(function ($q) use ($trimmed, $digits): void {
                $q->where('phone', $trimmed);
                if ($digits !== '') {
                    $q->orWhere('phone', $digits);
                    if (strlen($digits) >= 10) {
                        $lastTen = substr($digits, -10);
                        $q->orWhere('phone', $lastTen)
                            ->orWhere('phone', '+91'.$lastTen)
                            ->orWhere('phone', '91'.$lastTen);
                    }
                }
            })
            ->where('status', UserStatus::Active->value)
            ->whereHas('roles', fn ($r) => $r->where('name', 'mistri'))
            ->first();
    }

    public function render(): View
    {
        return view('livewire.partner.login');
    }
}
