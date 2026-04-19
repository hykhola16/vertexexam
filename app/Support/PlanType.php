<?php

namespace App\Support;

class PlanType
{
    public const TRIAL = 'trial';
    public const FREE = 'free';
    public const PREMIUM = 'premium';

    public static function all(): array
    {
        return [
            self::TRIAL,
            self::FREE,
            self::PREMIUM,
        ];
    }
}
