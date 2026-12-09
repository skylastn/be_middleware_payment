<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentModeType;
use App\Enums\UserRole;
use App\Jobs\SendMerchantCallback;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Model\Entity\User;
use App\Services\Network\NetworkService;
use App\Services\Payment\MidtransService;
use App\Services\Payment\XenditService;
use App\Services\System\RedisService;
use Illuminate\Database\Schema\Blueprint;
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
                'transaction_status' => 'settlement',
            ], 200),
        ]);

        $this->withHeader('Token', $project->value)
            ->getJson('/api/order/checkOrderStatus?reference=MTD-INV-001')
            ->assertStatus(200)
            ->assertJsonPath('data.transaction_status', 'settlement');

        $clientToken = app(RedisService::class)->generatePaymentToken(
            $project->id,
            $project->value,
            'MTD-INV-001',
            300
        );

        $this->withHeader('Token', $clientToken)
            ->getJson('/api/client/order/checkOrderStatus?reference=MTD-INV-001')
            ->assertStatus(200)
            ->assertJsonPath('data.transaction_status', 'settlement');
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
            ], 200),
        ]);

        $this->withHeader('Token', $project->value)
            ->getJson('/api/order/checkOrderStatus?reference=XND-INV-001')
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'PAID');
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

        $midtransService = new MidtransService(networkService: $midtransNetwork);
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

        $xenditService = new XenditService(networkService: $xenditNetwork);
        $this->assertSame('PAID', $xenditService->checkStatus($xenditOrder)['status']);
    }
}
