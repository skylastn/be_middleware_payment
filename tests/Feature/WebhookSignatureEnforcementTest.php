<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentModeType;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentMethod;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The SPNPay and Duitku webhooks used to skip signature verification whenever
 * credentials or the signature header were missing, which let anyone mark an
 * order as paid. These tests lock in the fail-closed behaviour.
 */
class WebhookSignatureEnforcementTest extends TestCase
{
    private function repository(string $gatewayKey, array $value): PaymentRepository
    {
        $gateway = PaymentGateway::firstOrCreate(
            ['key' => $gatewayKey],
            ['name' => ucfirst($gatewayKey), 'description' => $gatewayKey],
        );

        return PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => $gatewayKey.'_'.uniqid(),
            'mode' => PaymentModeType::sandbox->value,
            'value' => $value,
        ]);
    }

    private function pendingOrder(string $reference, int|string|null $repositoryId, string $paymentMethod = 'VA'): Order
    {
        return Order::create([
            'id' => 'WH-'.strtoupper(uniqid()),
            'type' => explode('-', $reference)[0],
            'reference' => $reference,
            'status' => OrderStatus::PENDING->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 10000,
            'payment_method' => $paymentMethod,
            'payment_repository_id' => $repositoryId,
        ]);
    }

    private function assertStillPending(Order $order): void
    {
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->getStatus());
    }

    public function test_spnpay_callback_without_signature_is_rejected(): void
    {
        $repository = $this->repository('spnpay', ['spnpay_secretkey' => 'sk', 'spnpay_token' => 'tk']);
        $order = $this->pendingOrder('SPN-INV-NOSIG', $repository->id);

        $this->postJson('/api/callback/spnpay', [
            'responseData' => ['merchantRef' => $order->reference, 'status' => 'success'],
        ])->assertStatus(400)->assertJsonPath('status', false);

        $this->assertStillPending($order);
    }

    public function test_spnpay_callback_with_wrong_signature_is_rejected(): void
    {
        $repository = $this->repository('spnpay', ['spnpay_secretkey' => 'sk', 'spnpay_token' => 'tk']);
        $order = $this->pendingOrder('SPN-INV-BADSIG', $repository->id);

        $this->withHeader('On-Signature', 'not-a-real-signature')
            ->postJson('/api/callback/spnpay', [
                'responseData' => ['merchantRef' => $order->reference, 'status' => 'success'],
            ])
            ->assertStatus(400);

        $this->assertStillPending($order);
    }

    public function test_spnpay_callback_without_configured_credentials_is_rejected(): void
    {
        $repository = $this->repository('spnpay', ['some_other_key' => 'x']);
        $order = $this->pendingOrder('SPN-INV-NOCRED', $repository->id);

        $this->withHeader('On-Signature', 'anything')
            ->postJson('/api/callback/spnpay', [
                'responseData' => ['merchantRef' => $order->reference, 'status' => 'success'],
            ])
            ->assertStatus(400)
            ->assertJsonPath('data', 'SPNPay callback verification is not configured');

        $this->assertStillPending($order);
    }

    public function test_spnpay_callback_with_valid_signature_is_accepted(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $gateway = PaymentGateway::firstOrCreate(['key' => 'spnpay'], ['name' => 'SPNPay', 'description' => 'SPNPay']);
        PaymentMethod::firstOrCreate(
            ['key' => 'VA', 'payment_gateway_id' => $gateway->id],
            ['name' => 'Virtual Account', 'is_active' => true],
        );
        Project::create([
            'name' => 'SPN Project', 'type' => 'SPN', 'slug' => 'spnpay', 'key' => 'spnkey',
            'secure' => 'spnsec', 'value' => 'spn_token_'.uniqid(), 'callback' => 'https://merchant.test/callback',
        ]);

        $secret = 'sk';
        $token = 'tk';
        $repository = $this->repository('spnpay', ['spnpay_secretkey' => $secret, 'spnpay_token' => $token]);
        $order = $this->pendingOrder('SPN-INV-VALID', $repository->id);

        $payload = ['responseData' => ['merchantRef' => $order->reference, 'status' => 'success']];
        $signature = hash_hmac('sha512', $secret.json_encode($payload), $token);

        $this->withHeader('On-Signature', $signature)
            ->postJson('/api/callback/spnpay', $payload)
            ->assertOk();

        $this->assertSame(OrderStatus::SUCCESS, $order->fresh()->getStatus());
    }

    public function test_duitku_callback_with_wrong_signature_is_rejected(): void
    {
        $repository = $this->repository('duitku', ['duitku_mk' => 'mk', 'duitku_mc' => 'mc']);
        $order = $this->pendingOrder('DUI-INV-BADSIG', $repository->id);

        $this->postJson('/api/callback/duitku', [
            'merchantOrderId' => $order->reference,
            'resultCode' => '00',
            'paymentCode' => 'VA',
            'amount' => '10000',
            'signature' => 'wrong-signature',
        ])->assertStatus(400);

        $this->assertStillPending($order);
    }

    public function test_duitku_callback_without_configured_credentials_is_rejected(): void
    {
        $repository = $this->repository('duitku', ['unrelated' => 'x']);
        $order = $this->pendingOrder('DUI-INV-NOCRED', $repository->id);

        $this->postJson('/api/callback/duitku', [
            'merchantOrderId' => $order->reference,
            'resultCode' => '00',
            'paymentCode' => 'VA',
            'amount' => '10000',
            'signature' => 'anything',
        ])->assertStatus(400)->assertJsonPath('data', 'Duitku callback verification is not configured');

        $this->assertStillPending($order);
    }

    public function test_duitku_callback_with_valid_signature_is_accepted(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $gateway = PaymentGateway::firstOrCreate(['key' => 'duitku'], ['name' => 'Duitku', 'description' => 'Duitku']);
        PaymentMethod::firstOrCreate(
            ['key' => 'VA', 'payment_gateway_id' => $gateway->id],
            ['name' => 'Virtual Account', 'is_active' => true],
        );
        Project::create([
            'name' => 'Duitku Project', 'type' => 'DUI', 'slug' => 'duitku', 'key' => 'duikey',
            'secure' => 'duisec', 'value' => 'dui_token_'.uniqid(), 'callback' => 'https://merchant.test/callback',
        ]);

        $repository = $this->repository('duitku', ['duitku_mk' => 'mk', 'duitku_mc' => 'mc']);
        $order = $this->pendingOrder('DUI-INV-VALID', $repository->id);

        $this->postJson('/api/callback/duitku', [
            'merchantOrderId' => $order->reference,
            'resultCode' => '00',
            'paymentCode' => 'VA',
            'amount' => '10000',
            'signature' => md5('mc'.'10000'.$order->reference.'mk'),
        ])->assertOk();

        $this->assertSame(OrderStatus::SUCCESS, $order->fresh()->getStatus());
    }

    public function test_spnpay_callback_with_wrong_signature_on_final_order_is_rejected(): void
    {
        $repository = $this->repository('spnpay', ['spnpay_secretkey' => 'sk', 'spnpay_token' => 'tk']);
        $order = $this->pendingOrder('SPN-INV-FINAL-BADSIG', $repository->id);
        $order->update(['status' => OrderStatus::SUCCESS->value]);

        $this->withHeader('On-Signature', 'not-a-real-signature')
            ->postJson('/api/callback/spnpay', [
                'responseData' => ['merchantRef' => $order->reference, 'status' => 'failed'],
            ])
            ->assertStatus(400)
            ->assertJsonPath('status', false);

        $this->assertSame(OrderStatus::SUCCESS, $order->fresh()->getStatus());
    }

    public function test_duitku_callback_with_wrong_signature_on_final_order_is_rejected(): void
    {
        $repository = $this->repository('duitku', ['duitku_mk' => 'mk', 'duitku_mc' => 'mc']);
        $order = $this->pendingOrder('DUI-INV-FINAL-BADSIG', $repository->id);
        $order->update(['status' => OrderStatus::SUCCESS->value]);

        $this->postJson('/api/callback/duitku', [
            'merchantOrderId' => $order->reference,
            'resultCode' => '01',
            'paymentCode' => 'VA',
            'amount' => '10000',
            'signature' => 'wrong-signature',
        ])
            ->assertStatus(400)
            ->assertJsonPath('status', false);

        $this->assertSame(OrderStatus::SUCCESS, $order->fresh()->getStatus());
    }

    public function test_xendit_callback_does_not_overwrite_final_order(): void
    {
        $token = 'xnd_callback_token_test';
        $repository = $this->repository('xendit', ['xendit_tokencallback' => $token]);
        $order = $this->pendingOrder('XND-INV-FINAL', $repository->id);
        $order->update(['status' => OrderStatus::SUCCESS->value]);

        $this->withHeader('x-callback-token', $token)
            ->postJson('/api/callback/xendit', [
                'external_id' => $order->reference,
                'status' => 'EXPIRED',
            ])
            ->assertOk();

        $this->assertSame(OrderStatus::SUCCESS, $order->fresh()->getStatus());
    }
}
