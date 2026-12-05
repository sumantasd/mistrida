<?php

namespace App\Support;

class PhoneNumber
{
    /**
     * Normalize Indian 10-digit or E.164 phone numbers to E.164 format.
     */
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $cleaned = preg_replace('/[\s\-\(\)]+/', '', trim($input));
        if ($cleaned === null || $cleaned === '') {
            return null;
        }

        if (preg_match('/^[6-9]\d{9}$/', $cleaned) === 1) {
            return '+91'.$cleaned;
        }

        if (preg_match('/^91([6-9]\d{9})$/', $cleaned, $matches) === 1) {
            return '+91'.$matches[1];
        }

        return $cleaned;
    }

    public static function isValidE164(?string $normalized): bool
    {
        if ($normalized === null) {
            return false;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $normalized) === 1;
    }
}
