<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingOtp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class BookingOtpService
{
    public const DEFAULT_TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    private const TIMEZONE = 'Asia/Kolkata';

    public function issueOtp(Booking $booking, string $purpose, ?int $ttlMinutes = null): BookingOtp
    {
        if (! in_array($purpose, [BookingOtp::PURPOSE_START_JOB, BookingOtp::PURPOSE_COMPLETE_JOB], true)) {
            throw ValidationException::withMessages(['purpose' => 'Invalid booking OTP purpose.']);
        }

        $ttl = $ttlMinutes ?? self::DEFAULT_TTL_MINUTES;
        $expiresAt = CarbonImmutable::now(self::TIMEZONE)->addMinutes($ttl);

        if ($purpose === BookingOtp::PURPOSE_START_JOB && $ttlMinutes === null && $booking->scheduled_date && $booking->scheduled_time) {
            $scheduledEndWindow = CarbonImmutable::parse(
                "{$booking->scheduled_date->toDateString()} {$booking->scheduled_time}",
                self::TIMEZONE
            )->addHours(4);

            if ($scheduledEndWindow->gt($expiresAt)) {
                $expiresAt = $scheduledEndWindow;
            }
        }

        return DB::transaction(function () use ($booking, $purpose, $expiresAt): BookingOtp {
            BookingOtp::query()
                ->where('booking_id', $booking->id)
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->update([
                    'invalidated_at' => now(),
                    'customer_code_encrypted' => null,
                ]);

            $code = (string) random_int(100000, 999999);

            return BookingOtp::create([
                'booking_id' => $booking->id,
                'customer_id' => $booking->customer_id,
                'mistri_id' => $booking->mistri_id,
                'purpose' => $purpose,
                'otp_hash' => Hash::make($code),
                'customer_code_encrypted' => Crypt::encryptString($code),
                'attempts' => 0,
                'max_attempts' => self::MAX_ATTEMPTS,
                'expires_at' => $expiresAt,
            ]);
        });
    }

    /**
     * Retrieve active OTP for display strictly to the authenticated booking owner.
     *
     * @return array{code: string, expires_at: mixed, attempts_remaining: int}|null
     */
    public function getCustomerOtp(User $customer, Booking $booking, string $purpose): ?array
    {
        if ((int) $booking->customer_id !== (int) $customer->id || ! $customer->hasRole('customer')) {
            throw new AuthorizationException('Only the booking owner can view this verification code.');
        }

        $otp = BookingOtp::query()
            ->where('booking_id', $booking->id)
            ->where('customer_id', $customer->id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->first();

        if ($otp === null || $otp->expires_at->isPast() || $otp->attempts >= $otp->max_attempts || ! $otp->customer_code_encrypted) {
            return null;
        }

        return [
            'code' => Crypt::decryptString($otp->customer_code_encrypted),
            'expires_at' => $otp->expires_at,
            'attempts_remaining' => max(0, $otp->max_attempts - $otp->attempts),
        ];
    }

    public function verifyAndConsume(Booking $booking, User $actor, string $purpose, string $submittedOtp): BookingOtp
    {
        $cleanOtp = preg_replace('/\D+/', '', trim($submittedOtp)) ?? '';
        if (strlen($cleanOtp) !== 6) {
            throw ValidationException::withMessages(['otp' => 'Please enter a valid 6-digit verification code.']);
        }

        $rateKey = "booking-otp:{$actor->id}:{$booking->id}:{$purpose}";
        if (RateLimiter::tooManyAttempts($rateKey, 10)) {
            $seconds = RateLimiter::availableIn($rateKey);
            throw ValidationException::withMessages([
                'otp' => "Too many verification attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $otpRecord = BookingOtp::query()
            ->where('booking_id', $booking->id)
            ->where('customer_id', $booking->customer_id)
            ->where('mistri_id', $booking->mistri_id)
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->whereNull('invalidated_at')
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($otpRecord === null) {
            throw ValidationException::withMessages([
                'otp' => 'No active verification code found for this step.',
            ]);
        }

        if ($otpRecord->expires_at->isPast()) {
            $otpRecord->update([
                'invalidated_at' => now(),
                'customer_code_encrypted' => null,
            ]);

            throw ValidationException::withMessages([
                'otp' => 'This verification code has expired. Please ask the customer to refresh their code.',
            ]);
        }

        if ($otpRecord->attempts >= $otpRecord->max_attempts) {
            $otpRecord->update([
                'invalidated_at' => now(),
                'customer_code_encrypted' => null,
            ]);

            throw ValidationException::withMessages([
                'otp' => 'Maximum verification attempts exceeded. Please ask the customer for a new code.',
            ]);
        }

        if (! Hash::check($cleanOtp, $otpRecord->otp_hash)) {
            RateLimiter::hit($rateKey, 600);
            $newAttempts = $otpRecord->attempts + 1;
            $updates = ['attempts' => $newAttempts];
            if ($newAttempts >= $otpRecord->max_attempts) {
                $updates['invalidated_at'] = now();
                $updates['customer_code_encrypted'] = null;
            }
            $otpRecord->update($updates);

            $remaining = max(0, $otpRecord->max_attempts - $newAttempts);
            $msg = $remaining > 0
                ? "Invalid verification code. {$remaining} attempt(s) remaining."
                : 'Invalid verification code. Maximum attempts exceeded; please request a new code.';

            throw ValidationException::withMessages(['otp' => $msg]);
        }

        RateLimiter::clear($rateKey);
        $otpRecord->update([
            'consumed_at' => now(),
            'customer_code_encrypted' => null,
        ]);

        return $otpRecord->fresh();
    }
}
