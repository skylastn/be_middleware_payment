<?php

namespace App\Services\Payment;

use App\Exceptions\StripeApiException;
use App\Http\Helper\LogHelper;
use App\Http\Helper\StripeSignatureHelper;
use App\Interface\PayoutGatewayInterface;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Payout;
use App\Repository\Payment\StripeRepository;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class StripePayoutService implements PayoutGatewayInterface
{
    private PaymentRepositoryService $paymentRepositoryService;

    private StripeRepository $stripeRepository;

    public function __construct(
        PaymentRepositoryService $paymentRepositoryService,
        StripeRepository $stripeRepository,
    ) {
        $this->paymentRepositoryService = $paymentRepositoryService;
        $this->stripeRepository = $stripeRepository;
    }

    public function execute(Payout $payout, array $bankDetails, string $mode): array
    {
        $paymentRepo = $this->paymentRepositoryService->getByPaymentGatewayKey('stripe', $mode);

        if (! $paymentRepo) {
            throw new Exception('Stripe Payment Repository Not Found');
        }

        $secretKey = $paymentRepo->getValue()['stripe_secretkey'] ?? '';

        if (empty($secretKey)) {
            throw new Exception('Stripe Secret Key Not Configured');
        }

        $amountInCents = (int) round($payout->amount * 100);

        try {
            $stripePayout = $this->stripeRepository->createPayout($secretKey, [
                'amount' => $amountInCents,
                'currency' => $payout->currency,
                'description' => 'Payout '.$payout->reference,
                'metadata' => [
                    'reference' => $payout->reference,
                ],
            ]);

            return [
                'transfer_id' => $stripePayout['id'] ?? null,
                'message' => 'Stripe payout created.',
                'gateway' => 'stripe',
                'stripe_response' => $stripePayout,
            ];
        } catch (StripeApiException $e) {
            $message = match (true) {
                Str::contains($e->getMessage(), 'insufficient funds')
                    || Str::contains($e->getMessage(), 'balance') => 'Platform balance is insufficient.',
                Str::contains($e->getMessage(), 'routing_number')
                    || Str::contains($e->getMessage(), 'account_number') => 'Invalid bank account details.',
                Str::contains($e->getMessage(), 'currency') => 'Currency not supported.',
                default => 'Stripe payout failed: '.$e->getMessage(),
            };

            LogHelper::sendErrorLog($e);

            throw new Exception($message, $e->getCode(), $e);
        }
    }

    public function handleWebhook(Request $request): array
    {
        $sigHeader = $request->header('Stripe-Signature');

        if (empty($sigHeader)) {
            throw new Exception('Missing Stripe-Signature header');
        }

        $payload = $request->getContent();

        $paymentRepos = PaymentRepository::whereHas('payment_gateway', function ($q) {
            $q->where('key', 'stripe');
        })->get();

        $event = null;

        foreach ($paymentRepos as $paymentRepo) {
            $webhookSecret = $paymentRepo->getValue()['stripe_webhooksecret'] ?? '';

            if (empty($webhookSecret)) {
                continue;
            }

            $event = StripeSignatureHelper::constructEvent($payload, $sigHeader, $webhookSecret);
            if ($event !== null) {
                break;
            }
        }

        if (! $event) {
            throw new Exception('Invalid Stripe webhook signature');
        }

        $status = (string) ($event['type'] ?? '');
        $isSuccess = $status === 'payout.paid';

        $eventObject = (array) ($event['data']['object'] ?? []);

        $reference = $eventObject['reference']
            ?? $eventObject['metadata']['reference']
            ?? null;

        if (empty($reference)) {
            throw new Exception('Reference not found in webhook event');
        }

        return [
            'reference' => $reference,
            'success' => $isSuccess,
            'gateway_status' => $status,
        ];
    }
}
