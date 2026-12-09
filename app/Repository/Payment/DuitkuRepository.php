<?php

namespace App\Repository\Payment;

use App\Enums\NetworkType;
use App\Services\Network\NetworkService;
use Exception;

class DuitkuRepository
{
    public function __construct(
        private NetworkService $networkService
    ) {}

    /**
     * Duitku API v2 inquiry (supports an explicit payment method).
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $config
     */
    public function createInvoice(array $params, array $config): ?string
    {
        $url = rtrim((string) $config['apiBaseUrl'], '/').'/webapi/api/merchant/v2/inquiry';

        return $this->post($url, ['Content-Type' => 'application/json'], $params);
    }

    /**
     * Duitku POP create invoice (hosted payment page).
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $config
     */
    public function createPopInvoice(array $params, array $config): string
    {
        $timestamp = (int) round(microtime(true) * 1000);
        $signature = hash('sha256', $config['merchantCode'].$timestamp.$config['apiKey']);

        $headers = [
            'Content-Type' => 'application/json',
            'x-duitku-signature' => $signature,
            'x-duitku-timestamp' => (string) $timestamp,
            'x-duitku-merchantcode' => (string) $config['merchantCode'],
        ];

        $url = rtrim((string) $config['popBaseUrl'], '/').'/api/merchant/createInvoice';

        return $this->post($url, $headers, $params);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function transactionStatus(string $merchantOrderId, array $config): string
    {
        $payload = [
            'merchantCode' => $config['merchantCode'],
            'merchantOrderId' => $merchantOrderId,
            'signature' => md5($config['merchantCode'].$merchantOrderId.$config['apiKey']),
        ];

        $url = rtrim((string) $config['popBaseUrl'], '/').'/api/merchant/transactionStatus';

        return $this->post($url, ['Content-Type' => 'application/json'], $payload);
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function getPaymentMethod(string|int $paymentAmount, array $config): string
    {
        $datetime = date('Y-m-d H:i:s');

        $payload = [
            'merchantCode' => $config['merchantCode'],
            'amount' => $paymentAmount,
            'datetime' => $datetime,
            'signature' => hash('sha256', $config['merchantCode'].$paymentAmount.$datetime.$config['apiKey']),
        ];

        $url = rtrim((string) $config['apiBaseUrl'], '/').'/webapi/api/merchant/paymentmethod/getpaymentmethod';

        return $this->post($url, ['Content-Type' => 'application/json'], $payload);
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $payload
     */
    private function post(string $url, array $headers, array $payload): string
    {
        try {
            $response = $this->networkService->sendRaw($url, NetworkType::POST, $headers, $payload);
        } catch (Exception $ex) {
            throw $ex;
        } catch (\Throwable $ex) {
            throw new Exception($ex->getMessage());
        }

        $body = $response->body();

        if (! $response->successful()) {
            $decoded = json_decode($body, true);
            $message = is_array($decoded) ? ($decoded['Message'] ?? $decoded['message'] ?? $decoded['responseMessage'] ?? null) : null;

            throw new Exception('Duitku Error: '.$response->status().' response: '.($message ?? $body));
        }

        $decoded = json_decode($body);
        if (isset($decoded->Message)) {
            throw new Exception($decoded->Message);
        }

        return $body;
    }
}
