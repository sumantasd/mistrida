<?php

namespace App\Support;

use App\Models\User;
use App\Services\Media\MediaStorageService;

class CustomerAvatar
{
    public const FALLBACK_PATH = 'images/avatars/mistri-neutral.svg';

    public static function url(?User $user): ?string
    {
        if (! $user || ! is_string($user->avatar_path) || trim($user->avatar_path) === '') {
            return null;
        }

        return app(MediaStorageService::class)->publicUrl($user->avatar_path);
    }

    public static function urlOrFallback(?User $user, ?string $fallbackUrl = null): string
    {
        return self::url($user)
            ?? $fallbackUrl
            ?? asset(self::FALLBACK_PATH);
    }

    public static function initials(?User $user): string
    {
        $name = trim((string) ($user?->name ?? ''));
        if ($name === '') {
            return 'C';
        }

        $initials = collect(explode(' ', $name))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => strtoupper(substr($part, 0, 1)))
            ->implode('');

        return $initials !== '' ? $initials : 'C';
    }
}
