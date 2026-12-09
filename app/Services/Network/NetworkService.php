<?php

namespace App\Services\Network;

use App\Enums\NetworkType;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class NetworkService
{
    private string $url;

    private NetworkType $method;

    private array $header;

    private ?array $body;

    public function __construct(
        string $url = '',
        NetworkType $method = NetworkType::GET,
        array $header = [],
        ?array $body = null
    ) {
        $this->url = $url;
        $this->method = $method;
        $this->header = $header;
        $this->body = $body;
    }

    public function send(
        string $url,
        NetworkType $method = NetworkType::GET,
        array $header = [],
        ?array $body = null,
        array $options = []
    ): ?string {
        return $this->sendRaw($url, $method, $header, $body, $options)->body();
    }

    public function sendRaw(
        string $url,
        NetworkType $method = NetworkType::GET,
        array $header = [],
        ?array $body = null,
        array $options = []
    ): Response {
        if ($body !== null && ! array_key_exists('body', $options) && ! array_key_exists('form_params', $options)) {
            $options['json'] = $body;
        }

        return Http::withHeaders($header)
            ->timeout(60)
            ->connectTimeout(10)
            ->send($method->value, $url, $options);
    }

    public function post(string $url, array $header = [], ?array $body = null, array $options = []): ?string
    {
        return $this->send($url, NetworkType::POST, $header, $body, $options);
    }

    public function get(string $url, array $header = []): ?string
    {
        return $this->send($url, NetworkType::GET, $header);
    }

    public function sendAsync(): ?string
    {
        return $this->send($this->url, $this->method, $this->header, $this->body);
    }
}
