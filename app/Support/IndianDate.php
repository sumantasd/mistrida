<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class IndianDate
{
    /**
     * Format a stored Carbon/date value as DD/MM/YYYY for display.
     */
    public static function formatForDisplay(mixed $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        if ($date instanceof \DateTimeInterface) {
            return $date->format('d/m/Y');
        }

        return Carbon::parse((string) $date)->format('d/m/Y');
    }

    /**
     * Parse DD/MM/YYYY (or canonical YYYY-MM-DD) into YYYY-MM-DD for database storage.
     * Rejects impossible dates (e.g. 31/02/1998), US MM/DD/YYYY (e.g. 01/27/1998), and future dates.
     */
    public static function parseDobToStorage(?string $input, string $field = 'dob'): ?string
    {
        $trimmed = trim((string) $input);
        if ($trimmed === '') {
            return null;
        }

        $parsed = null;

        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $trimmed, $m)) {
            $day = (int) $m[1];
            $month = (int) $m[2];
            $year = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                $parsed = Carbon::createFromDate($year, $month, $day)->startOfDay();
            }
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $trimmed, $m)) {
            $year = (int) $m[1];
            $month = (int) $m[2];
            $day = (int) $m[3];
            if (checkdate($month, $day, $year)) {
                $parsed = Carbon::createFromDate($year, $month, $day)->startOfDay();
            }
        }

        if ($parsed === null) {
            throw ValidationException::withMessages([
                $field => 'Please enter a valid date of birth in DD/MM/YYYY format.',
            ]);
        }

        if ($parsed->gt(now()->startOfDay())) {
            throw ValidationException::withMessages([
                $field => 'Date of birth cannot be in the future.',
            ]);
        }

        if ($parsed->lte(Carbon::createFromDate(1920, 1, 1)->startOfDay())) {
            throw ValidationException::withMessages([
                $field => 'Date of birth must be after 01/01/1920.',
            ]);
        }

        return $parsed->format('Y-m-d');
    }
}
