<?php

namespace App\Services\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BookingSettingsService
{
    private const DEFAULT_TIMEOUT_MINUTES = 60;
    private const DEFAULT_CANCELLATION_WINDOW_MINUTES = 30;
    private const DEFAULT_MAX_ADVANCE_DAYS = 30;

    public function responseTimeoutMinutes(): int
    {
        $value = $this->getSetting('response_timeout_minutes');
        if (is_numeric($value) && (int) $value >= 5) {
            return (int) $value;
        }

        $configured = (int) config('booking.response_timeout_minutes', self::DEFAULT_TIMEOUT_MINUTES);

        return $configured >= 5 ? $configured : self::DEFAULT_TIMEOUT_MINUTES;
    }

    public function cancellationWindowMinutes(): int
    {
        $value = $this->getSetting('cancellation_window_minutes');

        return is_numeric($value) && (int) $value >= 0
            ? (int) $value
            : self::DEFAULT_CANCELLATION_WINDOW_MINUTES;
    }

    public function allowCustomerCancellation(): bool
    {
        $value = $this->getSetting('allow_customer_cancellation');

        return $value !== null ? filter_var($value, FILTER_VALIDATE_BOOLEAN) : true;
    }

    public function maxAdvanceBookingDays(): int
    {
        $value = $this->getSetting('max_advance_booking_days');

        return is_numeric($value) && (int) $value >= 1
            ? (int) $value
            : self::DEFAULT_MAX_ADVANCE_DAYS;
    }

    private function getSetting(string $key): ?string
    {
        if (! Schema::hasTable('system_settings')) {
            return null;
        }

        $value = DB::table('system_settings')
            ->where('group', 'booking')
            ->where('key', $key)
            ->value('value');

        return $value !== null ? (string) $value : null;
    }
}
