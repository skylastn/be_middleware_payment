<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentModeType;
use App\Enums\ProjectSlug;
use App\Enums\UserRole;
use App\Http\Controllers\Api\OrderController;
use App\Jobs\SendMerchantCallback;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Model\Entity\User;
use App\Model\Response\Order\OrderStatusResource;
use App\Services\Network\NetworkService;
use App\Services\Payment\DuitkuService;
use App\Services\Payment\MidtransService;
use App\Services\Payment\OrderService;
use App\Services\Payment\XenditService;
use App\Services\System\ProjectService;
use App\Services\System\RedisService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\PaymentTestCase;

class OrderStatusAndCallbackConsistencyTest extends PaymentTestCase
{
    public function test_midtrans_check_order_status_works_for_merchant_and_client(): void
    {
        $gateway = PaymentGateway::create([
            'key' => 'midtrans',
            'name' => 'Midtrans',
            'description' => 'Midtrans',
        ]);

        $repo = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'midtrans_sandbox_test',
            'mode' => PaymentModeType::sandbox->value,
            'value' => [
                'midtrans_serverkey' => 'SB-Mid-server-test123',
                'midtrans_url' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
            ],
        ]);

        $project = Project::create([
            'name' => 'Midtrans Test',
            'type' => 'MTD',
            'slug' => 'midtrans',
            'key' => 'mtdkey',
            'secure' => 'mtdsec',
            'value' => 'mtd_token_'.Str::random(24),
            'callback' => 'https://merchant.example.com/callback',
        ]);

        Order::create([
            'id' => 'ORDER-MTD-001',
            'payment_repository_id' => $repo->id,
            'type' => 'MTD',
            'reference' => 'MTD-INV-001',
            'status' => OrderStatus::PENDING->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 50000,
        ]);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/MTD-INV-001/status' => Http::response([
                'order_id' => 'MTD-INV-001',
                'transaction_id' => 'trx_mtd_001',
                'transaction_status' => 'settlement',
                'gross_amount' => '50000.00',
                'payment_type' => 'qris',
                'currency' => 'IDR',
                'settlement_time' => '2026-12-09 09:00:00',
            ], 200),
        ]);

        $this->withHeader('Token', $project->value)
            ->getJson('/api/order/checkOrderStatus?reference=MTD-INV-001')
            ->assertStatus(200)
            ->assertJsonPath('data.reference', 'MTD-INV-001')
            ->assertJsonPath('data.merchant_order_id', 'INV-001')
            ->assertJsonPath('data.gateway', 'midtrans')
            ->assertJsonPath('data.status', 'SUCCESS')
            ->assertJsonPath('data.gateway_status', 'settlement')
            ->assertJsonPath('data.gateway_reference', 'trx_mtd_001')
            ->assertJsonPath('data.amount', 50000)
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.payment_method', 'qris')
            ->assertJsonPath('data.raw.transaction_status', 'settlement');

        $clientToken = app(RedisService::class)->generatePaymentToken(
            $project->id,
            $project->value,
            'MTD-INV-001',
            300
        );

        $this->withHeader('Token', $clientToken)
            ->getJson('/api/client/order/checkOrderStatus?reference=MTD-INV-001')
            ->assertStatus(200)
            ->assertJsonPath('data.gateway', 'midtrans')
            ->assertJsonPath('data.status', 'SUCCESS')
            ->assertJsonPath('data.gateway_status', 'settlement')
            ->assertJsonPath('data.raw.transaction_status', 'settlement');
    }

    public function test_xendit_check_order_status_works_via_invoice_id(): void
    {
        $gateway = PaymentGateway::create([
            'key' => 'xendit',
            'name' => 'Xendit',
            'description' => 'Xendit',
        ]);

        $repo = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'xendit_sandbox_test',
            'mode' => PaymentModeType::sandbox->value,
            'value' => [
                'xendit_secretkey' => 'xnd_development_test123',
                'xendit_tokencallback' => 'cb_token_123',
            ],
        ]);

        $project = Project::create([
            'name' => 'Xendit Test',
            'type' => 'XND',
            'slug' => 'xendit',
            'key' => 'xndkey',
            'secure' => 'xndsec',
            'value' => 'xnd_token_'.Str::random(24),
            'callback' => 'https://merchant.example.com/callback',
        ]);

        Order::create([
            'id' => 'ORDER-XND-001',
            'payment_repository_id' => $repo->id,
            'type' => 'XND',
            'reference' => 'XND-INV-001',
            'status' => OrderStatus::PENDING->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 75000,
            'response' => json_encode(['id' => 'inv_xendit_123']),
        ]);

        Http::fake([
            'https://api.xendit.co/v2/invoices/inv_xendit_123' => Http::response([
                'id' => 'inv_xendit_123',
                'external_id' => 'XND-INV-001',
                'status' => 'PAID',
                'amount' => 75000,
                'currency' => 'IDR',
                'payment_channel' => 'QRIS',
                'paid_at' => '2026-12-09T02:00:00.000Z',
            ], 200),
        ]);

        $this->withHeader('Token', $project->value)
            ->getJson('/api/order/checkOrderStatus?reference=XND-INV-001')
            ->assertStatus(200)
            ->assertJsonPath('data.reference', 'XND-INV-001')
            ->assertJsonPath('data.merchant_order_id', 'INV-001')
            ->assertJsonPath('data.gateway', 'xendit')
            ->assertJsonPath('data.status', 'SUCCESS')
            ->assertJsonPath('data.gateway_status', 'PAID')
            ->assertJsonPath('data.gateway_reference', 'inv_xendit_123')
            ->assertJsonPath('data.amount', 75000)
            ->assertJsonPath('data.currency', 'IDR')
            ->assertJsonPath('data.payment_method', 'QRIS')
            ->assertJsonPath('data.raw.status', 'PAID');
    }

    public function test_unsupported_gateway_check_order_status_returns_clear_error(): void
    {
        $project = Project::create([
            'name' => 'SPNPay Test',
            'type' => 'SPN',
            'slug' => 'spnpay',
            'key' => 'spnkey',
            'secure' => 'spnsec',
            'value' => 'spn_token_'.Str::random(24),
            'callback' => 'https://merchant.example.com/callback',
        ]);

        Order::create([
            'id' => 'ORDER-SPN-001',
            'type' => 'SPN',
            'reference' => 'SPN-INV-001',
            'status' => OrderStatus::PENDING->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 10000,
        ]);

        $this->withHeader('Token', $project->value)
            ->getJson('/api/order/checkOrderStatus?reference=SPN-INV-001')
            ->assertStatus(400)
            ->assertJsonPath('message', 'Status check is not supported for gateway: spnpay');
    }

    public function test_admin_resend_callback_dispatches_send_merchant_callback_job(): void
    {
        Queue::fake([SendMerchantCallback::class]);

        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin_resend@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);

        $project = Project::create([
            'name' => 'Resend Test',
            'type' => 'AD',
            'slug' => 'duitku',
            'key' => 'adkey',
            'secure' => 'adsec',
            'value' => 'ad_token_'.Str::random(24),
            'callback' => 'https://merchant.example.com/callback',
        ]);

        $order = Order::create([
            'id' => 'ORDER-AD-001',
            'type' => 'AD',
            'reference' => 'AD-FM-0000071-USXMMR',
            'payment_method' => 'BC',
            'status' => OrderStatus::SUCCESS->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 25000,
        ]);

        Sanctum::actingAs($admin, ['*']);

        $this->postJson("/api/admin/orders/{$order->getId()}/resend-callback")
            ->assertStatus(200);

        Queue::assertPushed(SendMerchantCallback::class, function (SendMerchantCallback $job) use ($project) {
            return $job->token === $project->value
                && $job->urlCallback === $project->callback
                && ($job->params['merchantOrderId'] ?? null) === 'FM-0000071-USXMMR'
                && ($job->params['reference'] ?? null) === 'AD-FM-0000071-USXMMR'
                && ($job->params['paymentCode'] ?? null) === 'BC'
                && ($job->params['resultCode'] ?? null) === '00';
        });
    }

    public function test_payout_rejects_invalid_gateway_and_returns_501_for_unimplemented_gateway(): void
    {
        $project = Project::create([
            'name' => 'Payout Test',
            'type' => 'PYT',
            'slug' => 'stripe',
            'key' => 'pytkey',
            'secure' => 'pytsec',
            'value' => 'pyt_token_'.Str::random(24),
            'callback' => 'https://merchant.example.com/callback',
        ]);

        $this->withHeader('Token', $project->value)
            ->postJson('/api/payout/create', [
                'amount' => 100,
                'gateway' => 'unknown_gw',
                'bank_details' => ['bank_account' => '123456'],
            ])
            ->assertStatus(422);

        Schema::create('payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('myr');
            $table->string('gateway');
            $table->string('status')->default('pending');
            $table->string('reference')->unique();
            $table->string('internal_id')->unique()->nullable();
            $table->text('request')->nullable();
            $table->text('response')->nullable();
            $table->text('callback')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payout_histories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('payout_id');
            $table->string('action', 50);
            $table->string('status', 50);
            $table->text('message')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('performed_at')->useCurrent();
        });

        $this->withHeader('Token', $project->value)
            ->postJson('/api/payout/create', [
                'amount' => 100,
                'gateway' => 'duitku',
                'mode' => 'sandbox',
                'bank_details' => ['bank_account' => '123456'],
            ])
            ->assertStatus(400)
            ->assertJson([
                'status' => false,
                'code' => 501,
            ]);
    }

    public function test_midtrans_and_xendit_check_status_use_injected_network_service(): void
    {
        $midtransGateway = PaymentGateway::create([
            'key' => 'midtrans',
            'name' => 'Midtrans',
            'description' => 'Midtrans',
        ]);
        $midtransRepo = PaymentRepository::create([
            'payment_gateway_id' => $midtransGateway->id,
            'key' => 'midtrans_di_test',
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['midtrans_serverkey' => 'SB-Mid-server-di'],
        ]);
        $midtransOrder = Order::create([
            'id' => 'ORDER-MTD-DI-001',
            'payment_repository_id' => $midtransRepo->id,
            'type' => 'MTD',
            'reference' => 'MTD-DI-001',
            'status' => OrderStatus::PENDING->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 10000,
        ]);

        $midtransNetwork = $this->createMock(NetworkService::class);
        $midtransNetwork->expects($this->once())
            ->method('get')
            ->with(
                'https://api.sandbox.midtrans.com/v2/MTD-DI-001/status',
                $this->arrayHasKey('Authorization')
            )
            ->willReturn(json_encode(['order_id' => 'MTD-DI-001', 'transaction_status' => 'settlement']));

        $midtransService = app(MidtransService::class, ['networkService' => $midtransNetwork]);
        $this->assertSame('settlement', $midtransService->checkStatus($midtransOrder)['transaction_status']);

        $xenditGateway = PaymentGateway::create([
            'key' => 'xendit',
            'name' => 'Xendit',
            'description' => 'Xendit',
        ]);
        $xenditRepo = PaymentRepository::create([
            'payment_gateway_id' => $xenditGateway->id,
            'key' => 'xendit_di_test',
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['xendit_secretkey' => 'xnd_development_di'],
        ]);
        $xenditOrder = Order::create([
            'id' => 'ORDER-XND-DI-001',
            'payment_repository_id' => $xenditRepo->id,
            'type' => 'XND',
            'reference' => 'XND-DI-001',
            'status' => OrderStatus::PENDING->value,
            'mode' => PaymentModeType::sandbox->value,
            'amount' => 20000,
            'response' => json_encode(['id' => 'inv_di_123']),
        ]);

        $xenditNetwork = $this->createMock(NetworkService::class);
        $xenditNetwork->expects($this->once())
            ->method('get')
            ->with(
                'https://api.xendit.co/v2/invoices/inv_di_123',
                $this->arrayHasKey('Authorization')
            )
            ->willReturn(json_encode(['id' => 'inv_di_123', 'status' => 'PAID']));

        $xenditService = app(XenditService::class, ['networkService' => $xenditNetwork]);
        $this->assertSame('PAID', $xenditService->checkStatus($xenditOrder)['status']);
    }

    public function test_order_status_resource_normalizes_duitku_and_stripe_responses(): void
    {
        $duitkuOrder = new Order([
            'reference' => 'DTK-INV-001',
            'payment_method' => 'BC',
            'amount' => 10000,
            'status' => OrderStatus::PENDING,
        ]);

        $duitkuResolved = (new OrderStatusResource($duitkuOrder, ProjectSlug::DUITKU, (object) [
            'merchantOrderId' => 'DTK-INV-001',
            'reference' => 'DS2026001',
            'amount' => '10000',
            'statusCode' => '00',
            'statusMessage' => 'SUCCESS',
        ]))->resolve();

        $this->assertSame('DTK-INV-001', $duitkuResolved['reference']);
        $this->assertSame('INV-001', $duitkuResolved['merchant_order_id']);
        $this->assertSame('duitku', $duitkuResolved['gateway']);
        $this->assertSame('SUCCESS', $duitkuResolved['status']);
        $this->assertSame('00', $duitkuResolved['gateway_status']);
        $this->assertSame('DS2026001', $duitkuResolved['gateway_reference']);
        $this->assertSame(10000.0, $duitkuResolved['amount']);
        $this->assertSame('IDR', $duitkuResolved['currency']);

        $stripeOrder = new Order([
            'reference' => 'STR-INV-002',
            'payment_method' => 'card',
            'amount' => 150,
            'status' => OrderStatus::PENDING,
        ]);

        $stripeResolved = (new OrderStatusResource($stripeOrder, ProjectSlug::STRIPE, (object) [
            'id' => 'cs_test_123',
            'object' => 'checkout.session',
            'payment_status' => 'paid',
            'status' => 'complete',
            'amount_total' => 15450,
            'currency' => 'myr',
            'payment_method_types' => ['card'],
            'created' => 1765242000,
        ]))->resolve();

        $this->assertSame('STR-INV-002', $stripeResolved['reference']);
        $this->assertSame('INV-002', $stripeResolved['merchant_order_id']);
        $this->assertSame('stripe', $stripeResolved['gateway']);
        $this->assertSame('SUCCESS', $stripeResolved['status']);
        $this->assertSame('paid', $stripeResolved['gateway_status']);
        $this->assertSame('cs_test_123', $stripeResolved['gateway_reference']);
        $this->assertSame(154.5, $stripeResolved['amount']);
        $this->assertSame('MYR', $stripeResolved['currency']);
        $this->assertSame('card', $stripeResolved['payment_method']);
        $this->assertNotNull($stripeResolved['paid_at']);
    }

    public function test_order_controller_check_order_status_uses_injected_gateway_services(): void
    {
        $order = new Order([
            'reference' => 'DTK-DI-001',
            'payment_method' => 'BC',
            'amount' => 15000,
            'status' => OrderStatus::PENDING,
        ]);

        $project = new Project(['type' => 'DTK', 'slug' => 'duitku']);

        $projectServiceMock = $this->createMock(ProjectService::class);
        $projectServiceMock->expects($this->once())->method('checkKey')->willReturn($project);

        $orderServiceMock = $this->createMock(OrderService::class);
        $orderServiceMock->expects($this->once())
            ->method('detailByReferenceAndKey')
            ->with('DTK-DI-001', 'DTK')
            ->willReturn($order);

        $duitkuMock = $this->createMock(DuitkuService::class);
        $duitkuMock->expects($this->once())
            ->method('checkStatus')
            ->with($order)
            ->willReturn((object) [
                'reference' => 'DS-DI-001',
                'amount' => '15000',
                'statusCode' => '00',
                'statusMessage' => 'SUCCESS',
            ]);

        $controller = app(OrderController::class, [
            'service' => $orderServiceMock,
            'projectService' => $projectServiceMock,
            'duitkuService' => $duitkuMock,
        ]);

        $response = $controller->checkOrderStatus(Request::create('/api/order/checkOrderStatus', 'GET', ['reference' => 'DTK-DI-001']));
        $payload = $response->getData(true);

        $this->assertTrue($payload['status']);
        $this->assertSame('duitku', $payload['data']['gateway']);
        $this->assertSame('SUCCESS', $payload['data']['status']);
        $this->assertSame('DS-DI-001', $payload['data']['gateway_reference']);
    }
}
