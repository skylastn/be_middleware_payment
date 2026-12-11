<?php

namespace App\Enums;

enum AccessResource: string
{
    case DASHBOARD = 'dashboard';
    case ORDER = 'order';
    case PROJECT = 'project';
    case PAYMENT_GATEWAY = 'payment_gateway';
    case REPOSITORY = 'repository';
    case PAYMENT_METHOD = 'payment_method';
    case PAYMENT_CATEGORY = 'payment_category';
    case UAT = 'uat';
    case QUEUE = 'queue';
    case GATEWAY_HISTORY = 'gateway_history';
    case LOG = 'log';
    case SETTING = 'setting';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $resource): string => $resource->value, self::cases());
    }

    public static function fromName(string|self|null $value): ?self
    {
        if ($value instanceof self || $value === null) {
            return $value;
        }

        $normalized = strtolower(trim($value));

        return match ($normalized) {
            'orders' => self::ORDER,
            'projects' => self::PROJECT,
            'payment-gateways', 'payment_gateways', 'gateway' => self::PAYMENT_GATEWAY,
            'payment-repositories', 'payment_repositories', 'repositories' => self::REPOSITORY,
            'payment-methods', 'payment_methods', 'methods' => self::PAYMENT_METHOD,
            'payment-categories', 'payment_categories', 'categories' => self::PAYMENT_CATEGORY,
            'uat-testing', 'uat_testing' => self::UAT,
            'gateway-history', 'gateway_history' => self::GATEWAY_HISTORY,
            'logs', 'log-viewer', 'log_viewer' => self::LOG,
            'settings' => self::SETTING,
            default => self::tryFrom($normalized),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::DASHBOARD => 'Dashboard',
            self::ORDER => 'Orders',
            self::PROJECT => 'Projects',
            self::PAYMENT_GATEWAY => 'Payment Gateways',
            self::REPOSITORY => 'Payment Repositories',
            self::PAYMENT_METHOD => 'Payment Methods',
            self::PAYMENT_CATEGORY => 'Payment Categories',
            self::UAT => 'UAT Test',
            self::QUEUE => 'Queue',
            self::GATEWAY_HISTORY => 'Gateway History',
            self::LOG => 'System Logs',
            self::SETTING => 'Settings',
        };
    }

    /**
     * Sidebar item key used by the backoffice shell.
     */
    public function navKey(): string
    {
        return match ($this) {
            self::DASHBOARD => 'dashboard',
            self::ORDER => 'orders',
            self::PROJECT => 'projects',
            self::PAYMENT_GATEWAY => 'payment-gateways',
            self::REPOSITORY => 'payment-repositories',
            self::PAYMENT_METHOD => 'payment-methods',
            self::PAYMENT_CATEGORY => 'payment-categories',
            self::UAT => 'uat-testing',
            self::QUEUE => 'queue',
            self::GATEWAY_HISTORY => 'gateway-history',
            self::LOG => 'logs',
            self::SETTING => 'settings',
        };
    }

    /**
     * Resources whose data can be narrowed down to specific records.
     */
    public function supportsTargets(): bool
    {
        return in_array($this, [self::REPOSITORY, self::PROJECT, self::ORDER], true);
    }

    /**
     * @return array<int, string>
     */
    public static function targetableValues(): array
    {
        return array_values(array_map(
            fn (self $resource): string => $resource->value,
            array_filter(self::cases(), fn (self $resource): bool => $resource->supportsTargets()),
        ));
    }
}
