<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case ADMIN_LOGIN = 'admin_login';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $purpose): string => $purpose->value, self::cases());
    }

    public static function fromName(string|self|null $value): ?self
    {
        if ($value instanceof self || $value === null) {
            return $value;
        }

        return self::tryFrom(strtolower(trim($value)));
    }
}
