<?php

namespace App\Enums;

enum StripePaymentMethodType: string
{
    case CARD = 'card';
    case FPX = 'fpx';
    case GRABPAY = 'grabpay';
    case LINK = 'link';
    case ALIPAY = 'alipay';
    case BANCONTACT = 'bancontact';
    case EPS = 'eps';
    case GIROPAY = 'giropay';
    case IDEAL = 'ideal';
    case P24 = 'p24';
    case PAYNOW = 'paynow';
    case SEPA_DEBIT = 'sepa_debit';
    case SOFORT = 'sofort';
    case WECHAT_PAY = 'wechat_pay';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }

    public static function fromName(string|self|null $value): ?self
    {
        if ($value instanceof self || $value === null) {
            return $value;
        }

        $normalized = strtolower(trim($value));

        return match ($normalized) {
            'card_stripe' => self::CARD,
            'fpx_stripe' => self::FPX,
            'grabpay_stripe' => self::GRABPAY,
            'link_stripe' => self::LINK,
            'alipay_stripe' => self::ALIPAY,
            'bancontact_stripe' => self::BANCONTACT,
            'eps_stripe' => self::EPS,
            'giropay_stripe' => self::GIROPAY,
            'ideal_stripe' => self::IDEAL,
            'p24_stripe' => self::P24,
            'paynow_stripe' => self::PAYNOW,
            'sepa_debit_stripe', 'sepa_stripe' => self::SEPA_DEBIT,
            'sofort_stripe' => self::SOFORT,
            'wechat_pay_stripe', 'wechat_stripe' => self::WECHAT_PAY,
            default => self::tryFrom($normalized),
        };
    }

    /**
     * Payment method types shown on hosted checkout when the request does not pin one.
     *
     * @return array<int, string>
     */
    public static function defaultCheckoutValues(): array
    {
        return [self::CARD->value, self::FPX->value, self::GRABPAY->value, self::LINK->value];
    }
}
