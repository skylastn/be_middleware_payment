<?php

namespace App\Model\Response\Order;

use App\Enums\OrderStatus;
use App\Enums\ProjectSlug;
use App\Model\Entity\Order;
use App\Model\Response\ResponseResource;
use App\Services\Payment\BankAgiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrderStatusResource extends ResponseResource
{
    private const STRIPE_ZERO_DECIMAL_CURRENCIES = [
        'bif', 'clp', 'djf', 'gnf', 'jpy', 'kmf', 'krw', 'mga',
        'pyg', 'rwf', 'ugx', 'vnd', 'vuv', 'xaf', 'xof', 'xpf',
    ];

    private Order $order;

    private ProjectSlug $gateway;

    /** @var array<string, mixed> */
    private array $raw;

    /**
     * @param  array<string, mixed>|object  $raw
     */
    public function __construct(Order $order, ProjectSlug $gateway, array|object $raw)
    {
        $this->order = $order;
        $this->gateway = $gateway;
        $this->raw = is_array($raw)
            ? $raw
            : (json_decode(json_encode($raw) ?: '{}', true) ?: []);

        parent::__construct($this->raw);
    }

    public function toArray(Request $request): array
    {
        $normalized = $this->normalizeByGateway();

        return [
            'reference' => $this->order->getReference(),
            'merchant_order_id' => $this->order->getMerchantOrderId(),
            'gateway' => $this->gateway->value,
            'status' => $normalized['status']->value,
            'gateway_status' => $normalized['gateway_status'],
            'gateway_reference' => $normalized['gateway_reference'],
            'amount' => $normalized['amount'],
            'currency' => $normalized['currency'],
            'payment_method' => $normalized['payment_method'],
            'paid_at' => $normalized['paid_at'],
            'raw' => $this->raw,
        ];
    }

    /**
     * @return array{
     *     status: OrderStatus,
     *     gateway_status: ?string,
     *     gateway_reference: ?string,
     *     amount: float,
     *     currency: string,
     *     payment_method: ?string,
     *     paid_at: ?string,
     * }
     */
    private function normalizeByGateway(): array
    {
        return match ($this->gateway) {
            ProjectSlug::DUITKU => $this->normalizeDuitku(),
            ProjectSlug::MIDTRANS => $this->normalizeMidtrans(),
            ProjectSlug::XENDIT => $this->normalizeXendit(),
            ProjectSlug::STRIPE => $this->normalizeStripe(),
            ProjectSlug::BANK_AGI => $this->normalizeBankAgi(),
            default => [
                'status' => $this->order->getStatus() ?? OrderStatus::PENDING,
                'gateway_status' => null,
                'gateway_reference' => $this->order->getGatewayReference(),
                'amount' => (float) ($this->order->getAmount() ?? 0),
                'currency' => 'IDR',
                'payment_method' => $this->order->getPaymentMethod(),
                'paid_at' => null,
            ],
        };
    }

    private function normalizeDuitku(): array
    {
        $statusCode = isset($this->raw['statusCode']) ? (string) $this->raw['statusCode'] : null;
        $statusMessage = isset($this->raw['statusMessage']) ? (string) $this->raw['statusMessage'] : null;

        $status = match ($statusCode) {
            '00' => OrderStatus::SUCCESS,
            '01' => OrderStatus::PENDING,
            '02' => Str::contains((string) $statusMessage, 'EXPIRE', ignoreCase: true)
                ? OrderStatus::EXPIRED
                : OrderStatus::FAILED,
            default => $this->order->getStatus() ?? OrderStatus::PENDING,
        };

        return [
            'status' => $status,
            'gateway_status' => $statusCode ?? $statusMessage,
            'gateway_reference' => $this->stringOrNull($this->raw['reference'] ?? null) ?? $this->order->getGatewayReference(),
            'amount' => (float) ($this->raw['amount'] ?? $this->order->getAmount() ?? 0),
            'currency' => 'IDR',
            'payment_method' => $this->order->getPaymentMethod(),
            'paid_at' => $status === OrderStatus::SUCCESS
                ? $this->parseDate($this->raw['paidAt'] ?? $this->raw['paymentTime'] ?? null)
                : null,
        ];
    }

    private function normalizeMidtrans(): array
    {
        $txStatus = strtolower((string) ($this->raw['transaction_status'] ?? ''));
        $paymentType = strtolower((string) ($this->raw['payment_type'] ?? ''));
        $fraudStatus = strtolower((string) ($this->raw['fraud_status'] ?? ''));

        $status = match ($txStatus) {
            'capture' => $paymentType === 'credit_card' && $fraudStatus === 'challenge'
                ? OrderStatus::FAILED
                : OrderStatus::SUCCESS,
            'settlement' => OrderStatus::SUCCESS,
            'pending' => OrderStatus::PENDING,
            'expire' => OrderStatus::EXPIRED,
            'deny', 'cancel', 'failure' => OrderStatus::FAILED,
            default => $this->order->getStatus() ?? OrderStatus::PENDING,
        };

        return [
            'status' => $status,
            'gateway_status' => $this->stringOrNull($this->raw['transaction_status'] ?? $this->raw['status_code'] ?? null),
            'gateway_reference' => $this->stringOrNull($this->raw['transaction_id'] ?? null) ?? $this->order->getGatewayReference(),
            'amount' => (float) ($this->raw['gross_amount'] ?? $this->order->getAmount() ?? 0),
            'currency' => strtoupper((string) ($this->raw['currency'] ?? 'IDR')),
            'payment_method' => $this->stringOrNull($this->raw['payment_type'] ?? null) ?? $this->order->getPaymentMethod(),
            'paid_at' => $status === OrderStatus::SUCCESS
                ? $this->parseDate($this->raw['settlement_time'] ?? $this->raw['transaction_time'] ?? null)
                : null,
        ];
    }

    private function normalizeXendit(): array
    {
        $rawStatus = $this->stringOrNull($this->raw['status'] ?? null);
        $status = OrderStatus::fromName($rawStatus) ?? $this->order->getStatus() ?? OrderStatus::PENDING;

        return [
            'status' => $status,
            'gateway_status' => $rawStatus,
            'gateway_reference' => $this->stringOrNull($this->raw['id'] ?? null) ?? $this->order->getGatewayReference(),
            'amount' => (float) ($this->raw['amount'] ?? $this->order->getAmount() ?? 0),
            'currency' => strtoupper((string) ($this->raw['currency'] ?? 'IDR')),
            'payment_method' => $this->stringOrNull($this->raw['payment_channel'] ?? $this->raw['payment_method'] ?? null)
                ?? $this->order->getPaymentMethod(),
            'paid_at' => $this->parseDate($this->raw['paid_at'] ?? null),
        ];
    }

    private function normalizeStripe(): array
    {
        $object = $this->raw['object'] ?? null;
        $currency = strtolower((string) ($this->raw['currency'] ?? 'myr'));

        if ($object === 'checkout.session') {
            $paymentStatus = $this->stringOrNull($this->raw['payment_status'] ?? null);
            $sessionStatus = $this->stringOrNull($this->raw['status'] ?? null);
            $piStatus = is_array($this->raw['payment_intent'] ?? null)
                ? $this->stringOrNull($this->raw['payment_intent']['status'] ?? null)
                : null;

            $status = match (true) {
                $paymentStatus === 'paid' => OrderStatus::SUCCESS,
                $sessionStatus === 'expired' => OrderStatus::EXPIRED,
                $piStatus === 'canceled' => OrderStatus::FAILED,
                $sessionStatus === 'open', $paymentStatus === 'unpaid' => OrderStatus::PENDING,
                default => $this->order->getStatus() ?? OrderStatus::PENDING,
            };

            $gatewayStatus = $paymentStatus ?? $sessionStatus;
            $rawAmount = $this->raw['amount_total'] ?? null;
        } else {
            $piStatus = $this->stringOrNull($this->raw['status'] ?? null);
            $status = match ($piStatus) {
                'succeeded' => OrderStatus::SUCCESS,
                'canceled' => OrderStatus::FAILED,
                'requires_payment_method', 'requires_confirmation', 'requires_action', 'processing' => OrderStatus::PENDING,
                default => $this->order->getStatus() ?? OrderStatus::PENDING,
            };

            $gatewayStatus = $piStatus;
            $rawAmount = $this->raw['amount'] ?? null;
        }

        $amount = $this->order->getAmount() ?? 0.0;
        if ($rawAmount !== null && is_numeric($rawAmount)) {
            $amount = in_array($currency, self::STRIPE_ZERO_DECIMAL_CURRENCIES, true)
                ? (float) $rawAmount
                : round(((float) $rawAmount) / 100, 2);
        }

        $paymentMethodTypes = $this->raw['payment_method_types'] ?? null;
        $method = is_array($paymentMethodTypes) && isset($paymentMethodTypes[0])
            ? $this->stringOrNull($paymentMethodTypes[0])
            : null;

        $paidAt = null;
        if ($status === OrderStatus::SUCCESS && isset($this->raw['created']) && is_numeric($this->raw['created'])) {
            $paidAt = $this->formatDate(Carbon::createFromTimestamp((int) $this->raw['created']));
        }

        return [
            'status' => $status,
            'gateway_status' => $gatewayStatus,
            'gateway_reference' => $this->stringOrNull($this->raw['id'] ?? null) ?? $this->order->getGatewayReference(),
            'amount' => (float) $amount,
            'currency' => strtoupper($currency),
            'payment_method' => $method ?? $this->order->getPaymentMethod(),
            'paid_at' => $paidAt,
        ];
    }

    private function normalizeBankAgi(): array
    {
        $txStatus = $this->stringOrNull($this->raw['latestTransactionStatus'] ?? null);
        $status = BankAgiService::mapCallbackStatus($txStatus)
            ?? $this->order->getStatus()
            ?? OrderStatus::PENDING;

        $rawAmount = is_array($this->raw['amount'] ?? null) ? ($this->raw['amount']['value'] ?? null) : null;
        $rawCurrency = is_array($this->raw['amount'] ?? null) ? ($this->raw['amount']['currency'] ?? null) : null;

        return [
            'status' => $status,
            'gateway_status' => $txStatus,
            'gateway_reference' => $this->stringOrNull($this->raw['originalReferenceNo'] ?? null)
                ?? $this->order->getGatewayReference(),
            'amount' => (float) ($rawAmount ?? $this->order->getAmount() ?? 0),
            'currency' => strtoupper((string) ($rawCurrency ?? 'IDR')),
            'payment_method' => $this->order->getPaymentMethod() ?: 'qris',
            'paid_at' => $this->parseDate($this->raw['paidTime'] ?? null),
        ];
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private function parseDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return $this->formatDate(Carbon::parse($value));
        } catch (\Throwable) {
            return null;
        }
    }
}
