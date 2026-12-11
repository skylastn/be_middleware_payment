<?php

namespace App\Enums;

enum AccessScope: string
{
    case ALL = 'all';
    case SELECTED = 'selected';
    case NONE = 'none';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $scope): string => $scope->value, self::cases());
    }

    public static function fromName(string|self|null $value): ?self
    {
        if ($value instanceof self || $value === null) {
            return $value;
        }

        $normalized = strtolower(trim($value));

        return match ($normalized) {
            'all', 'full', '*' => self::ALL,
            'selected', 'specific', 'some' => self::SELECTED,
            'none', 'deny', 'denied', 'off', 'false', '0' => self::NONE,
            default => self::tryFrom($normalized),
        };
    }

    public function isAll(): bool
    {
        return $this === self::ALL;
    }

    public function isSelected(): bool
    {
        return $this === self::SELECTED;
    }

    public function isNone(): bool
    {
        return $this === self::NONE;
    }
}
