<?php

namespace Tests\Unit;

use App\Http\Helper\LogHelper;
use Tests\TestCase;

class LogRedactionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Production behaviour is the default under test.
        config(['app.debug' => false]);
    }

    public function test_gateway_credential_keys_are_redacted(): void
    {
        $redacted = LogHelper::redactSensitiveData([
            'duitku_mk' => 'merchant-key',
            'duitku_mc' => 'merchant-code',
            'spnpay_secretkey' => 'spn-secret',
            'spnpay_token' => 'spn-token',
            'midtrans_serverkey' => 'mid-server',
            'stripe_secretkey' => 'stripe-secret',
            'api_secret_paprika' => 'paprika-secret',
        ]);

        foreach ($redacted as $value) {
            $this->assertSame('***REDACTED***', $value);
        }
    }

    public function test_key_matching_ignores_case_and_separators(): void
    {
        $redacted = LogHelper::redactSensitiveData([
            'X-SIGNATURE' => 'sig',
            'x_signature' => 'sig',
            'Authorization' => 'Bearer abc',
            'API_KEY' => 'key',
        ]);

        $this->assertSame('***REDACTED***', $redacted['X-SIGNATURE']);
        $this->assertSame('***REDACTED***', $redacted['x_signature']);
        $this->assertSame('***REDACTED***', $redacted['Authorization']);
        $this->assertSame('***REDACTED***', $redacted['API_KEY']);
    }

    public function test_headers_logged_as_json_strings_are_redacted(): void
    {
        // SPNPay and Paprika log a json_encode()d list of "Name: value" strings,
        // which key-based redaction alone cannot see.
        $payload = [
            'header' => json_encode([
                'On-Key: spnpay-secret-key',
                'On-Token: spnpay-token',
                'Content-Type: application/json',
            ]),
        ];

        $decoded = json_decode(LogHelper::redactSensitiveData($payload)['header'], true);

        $this->assertSame('On-Key: ***REDACTED***', $decoded[0]);
        $this->assertSame('On-Token: ***REDACTED***', $decoded[1]);
        $this->assertSame('Content-Type: application/json', $decoded[2]);
    }

    public function test_plain_header_lines_are_redacted(): void
    {
        $this->assertSame(
            'Authorization: ***REDACTED***',
            LogHelper::redactSensitiveData('Authorization: Bearer abc123')
        );

        $this->assertSame(
            'X-Signature: ***REDACTED***',
            LogHelper::redactSensitiveData('X-Signature=deadbeef')
        );
    }

    public function test_non_sensitive_values_are_preserved(): void
    {
        $payload = [
            'reference' => 'INV-1001',
            'status' => 'SUCCESS',
            'amount' => 10000,
            'note' => 'reference: INV-1001',
        ];

        $this->assertSame($payload, LogHelper::redactSensitiveData($payload));
    }

    public function test_redaction_is_skipped_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);

        $payload = [
            'Authorization' => 'Bearer secret-token',
            'X-SIGNATURE' => 'secret-signature',
            'body' => ['duitku_mk' => 'secret-merchant-key'],
        ];

        $this->assertSame($payload, LogHelper::redactSensitiveData($payload));
    }

    public function test_redaction_stays_active_when_debug_is_disabled(): void
    {
        config(['app.debug' => false]);

        $redacted = LogHelper::redactSensitiveData([
            'Authorization' => 'Bearer secret-token',
            'body' => ['duitku_mk' => 'secret-merchant-key'],
        ]);

        $this->assertSame('***REDACTED***', $redacted['Authorization']);
        $this->assertSame('***REDACTED***', $redacted['body']['duitku_mk']);
    }
}
