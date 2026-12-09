<?php

namespace App\Repository\Payment;

use App\Enums\NetworkType;
use App\Exceptions\StripeApiException;
use App\Services\Network\NetworkService;
use Exception;
use Illuminate\Http\Client\Response;

class StripeRepository
{
    private const API_BASE_URL = 'https://api.stripe.com/v1';

    public function __construct(
        private NetworkService $networkService
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createCheckoutSession(string $secretKey, array $params): array
    {
        return $this->post($secretKey, '/checkout/sessions', $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function retrieveCheckoutSession(string $secretKey, string $sessionId, array $params = []): array
    {
        return $this->get($secretKey, '/checkout/sessions/'.$sessionId, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createPaymentIntent(string $secretKey, array $params): array
    {
        return $this->post($secretKey, '/payment_intents', $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function retrievePaymentIntent(string $secretKey, string $paymentIntentId, array $params = []): array
    {
        return $this->get($secretKey, '/payment_intents/'.$paymentIntentId, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function confirmPaymentIntent(string $secretKey, string $paymentIntentId, array $params = []): array
    {
        return $this->post($secretKey, '/payment_intents/'.$paymentIntentId.'/confirm', $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function listPaymentIntents(string $secretKey, array $params = []): array
    {
        return $this->get($secretKey, '/payment_intents', $params);
    }

    /**
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    public function createToken(string $secretKey, array $card): array
    {
        return $this->post($secretKey, '/tokens', ['card' => $card]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createPaymentMethod(string $secretKey, array $params): array
    {
        return $this->post($secretKey, '/payment_methods', $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createPayout(string $secretKey, array $params): array
    {
        return $this->post($secretKey, '/payouts', $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function post(string $secretKey, string $path, array $params): array
    {
        return $this->send($secretKey, NetworkType::POST, $path, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function get(string $secretKey, string $path, array $params = []): array
    {
        $url = self::API_BASE_URL.$path;
        $flattened = $this->flatten($params);
        if ($flattened !== []) {
            $url .= '?'.http_build_query($flattened);
        }

        return $this->request($secretKey, NetworkType::GET, $url, null);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function send(string $secretKey, NetworkType $method, string $path, array $params): array
    {
        return $this->request($secretKey, $method, self::API_BASE_URL.$path, $this->flatten($params));
    }

    /**
     * @param  array<string, mixed>|null  $form
     * @return array<string, mixed>
     */
    private function request(string $secretKey, NetworkType $method, string $url, ?array $form): array
    {
        if ($secretKey === '') {
            throw new StripeApiException('Stripe Secret Key Not Configured');
        }

        $headers = [
            'Authorization' => 'Bearer '.$secretKey,
            'Accept' => 'application/json',
        ];

        $options = [];
        if ($form !== null) {
            $options['form_params'] = $form;
        }

        try {
            $response = $this->networkService->sendRaw($url, $method, $headers, null, $options);
        } catch (Exception $ex) {
            throw $ex;
        } catch (\Throwable $ex) {
            throw new StripeApiException($ex->getMessage());
        }

        return $this->decode($response);
    }

    /**
     * Flatten a nested params array into Stripe's bracket notation.
     *
     * @param  array<string|int, mixed>  $params
     * @return array<string, mixed>
     */
    private function flatten(array $params, string $prefix = ''): array
    {
        $flat = [];

        foreach ($params as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'['.$key.']';

            if ($value === null) {
                continue;
            }

            if (is_array($value)) {
                $flat += $this->flatten($value, $name);

                continue;
            }

            $flat[$name] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
        }

        return $flat;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(Response $response): array
    {
        $body = (string) $response->body();
        $decoded = json_decode($body, true);

        if (! is_array($decoded)) {
            throw new StripeApiException('Stripe returned an invalid response: '.$body);
        }

        if (! $response->successful() || isset($decoded['error'])) {
            $error = is_array($decoded['error'] ?? null) ? $decoded['error'] : [];

            throw new StripeApiException(
                (string) ($error['message'] ?? 'Stripe request failed with HTTP '.$response->status()),
                isset($error['code']) ? (string) $error['code'] : null,
                isset($error['type']) ? (string) $error['type'] : null,
                $response->status(),
            );
        }

        return $decoded;
    }
}
