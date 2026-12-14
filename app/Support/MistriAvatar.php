<?php

namespace App\Support;

class MistriAvatar
{
    public const MALE_PATH = 'images/avatars/mistri-male.svg';

    public const FEMALE_PATH = 'images/avatars/mistri-female.svg';

    public const NEUTRAL_PATH = 'images/avatars/mistri-neutral.svg';

    public static function relativePath(?string $gender): string
    {
        return match (strtolower(trim((string) $gender))) {
            'male' => self::MALE_PATH,
            'female' => self::FEMALE_PATH,
            default => self::NEUTRAL_PATH,
        };
    }

    public static function url(?string $gender): string
    {
        return asset(self::relativePath($gender));
    }
}
