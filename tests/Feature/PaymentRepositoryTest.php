<?php

namespace Tests\Feature;

use App\Enums\PaymentModeType;
use App\Enums\ProjectSlug;
use App\Enums\UserRole;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Model\Entity\User;
use Database\Seeders\PaymentRepoSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use Tests\Support\PaymentTestCase;

class PaymentRepositoryTest extends PaymentTestCase
{
    private User $admin;

    private PaymentGateway $gateway;

    private PaymentRepository $repo;

    private string $privateKeyPem;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin-test-'.uniqid().'@example.com',
            'password' => Hash::make('password'),
            'role' => UserRole::ADMIN,
        ]);

        $keyPair = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        openssl_pkey_export($keyPair, $privateKeyPem);
        $this->privateKeyPem = $privateKeyPem;

        $this->gateway = PaymentGateway::create([
            'key' => 'paprika',
            'name' => 'Paprika Feature',
            'description' => 'Paprika Feature Test',
        ]);

        $this->repo = PaymentRepository::create([
            'payment_gateway_id' => $this->gateway->id,
            'key' => 'paprika_feat_'.uniqid(),
            'mode' => PaymentModeType::sandbox->value,
            'value' => [
                'api_key_paprika' => 'test-api-key',
                'api_secret_paprika' => 'test-api-secret',
                'api_client' => 'test-api-client',
                'api_secret' => 'test-api-secret',
                'base_url' => 'https://sandbox.paprika.test',
                'private_key' => $this->privateKeyPem,
            ],
        ]);

        Order::where('reference', 'like', 'TEST-%')->forceDelete();
    }

    protected function tearDown(): void
    {
        Order::where('reference', 'like', 'TEST-%')->forceDelete();

        if ($this->repo && $this->repo->exists) {
            $this->repo->forceDelete();
        }
        if ($this->gateway && $this->gateway->exists) {
            $this->gateway->forceDelete();
        }
        if ($this->admin && $this->admin->exists) {
            $this->admin->forceDelete();
        }
        Project::where('type', 'TEST')->delete();

        parent::tearDown();
    }

    private function fakePaprikaApis(): void
    {
        Http::fake([
            '*/api/snap/v1.0/access-token/b2b*' => Http::response([
                'accessToken' => 'fake-access-token',
                'tokenType' => 'Bearer',
                'expiresIn' => 3600,
            ], 200),

            '*/api/snap/v1.0/qr/qr-mpm-generate*' => Http::response([
                'responseCode' => '200',
                'responseMessage' => 'Success',
                'qrContent' => 'qr://fake-qr-code-feature',
                'merchantId' => 'TEST-MERCHANT',
                'referenceNo' => 'TEST-PAPRIKA-FEAT',
            ], 200),
        ]);
    }

    public function test_admin_can_execute_test_order_with_version(): void
    {
        $this->fakePaprikaApis();
        Redis::shouldReceive('incr')->andReturn(1);
        Redis::shouldReceive('expire')->andReturn(true);
        Redis::shouldReceive('setex')->once()->andReturn(true);

        Sanctum::actingAs($this->admin);

        $response = $this->postJson("/api/admin/payment-repositories/{$this->repo->id}/test-order", [
            'amount' => 50000,
            'currency' => 'IDR',
            'email' => 'admin-tester@example.com',
            'name' => 'Admin Tester',
            'version' => '2',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('status', true);
        $response->assertJsonPath('data.success', true);
        $response->assertJsonPath('data.version', '2');
        $this->assertStringContainsString('/detailpayment?token=', $response->json('data.checkout_url'));
    }

    public function test_merchant_cannot_show_or_update_payment_repository(): void
    {
        $token = 'test-merchant-token-'.uniqid();
        $project = Project::create([
            'name' => 'Test Project',
            'type' => 'TEST',
            'key' => 'test_key',
            'secure' => 'test_secure',
            'value' => $token,
            'callback' => 'https://example.com/callback',
            'slug' => ProjectSlug::STRIPE,
        ]);

        $showResponse = $this->withHeader('Token', $token)
            ->getJson("/api/payment-repositories/{$this->repo->id}");

        $showResponse->assertUnauthorized();

        $updateResponse = $this->withHeader('Token', $token)
            ->putJson("/api/payment-repositories/{$this->repo->id}", [
                'mode' => 'sandbox',
                'value' => [
                    'stripe_publishablekey' => 'pk_test_updated',
                    'stripe_secretkey' => 'sk_test_updated',
                ],
            ]);

        $updateResponse->assertUnauthorized();
        $this->assertSame($this->repo->getValue(), $this->repo->fresh()->getValue());

        $project->forceDelete();
    }

    public function test_payment_repo_seeder_seeds_bank_agi_repositories(): void
    {
        $this->seed(PaymentRepoSeeder::class);

        $gateway = PaymentGateway::where('key', 'bank_agi')->first();
        $this->assertNotNull($gateway);

        foreach (PaymentModeType::cases() as $mode) {
            $repo = PaymentRepository::where('payment_gateway_id', $gateway->id)
                ->where('mode', $mode->value)
                ->first();

            $this->assertNotNull($repo);
            $this->assertSame('default_bank_agi_'.$mode->value, $repo->key);
            $value = $repo->getValue();
            $this->assertArrayHasKey('base_url', $value);
            $this->assertArrayHasKey('bank_client_id', $value);
            $this->assertArrayHasKey('bank_client_secret', $value);
            $this->assertArrayHasKey('merchant_id', $value);
            $this->assertArrayHasKey('merchant_user', $value);
            $this->assertArrayHasKey('channel_id', $value);
            $this->assertArrayHasKey('validity_period', $value);
        }
    }

    public function test_test_order_project_uses_random_credentials_not_hardcoded_ones(): void
    {
        $this->fakePaprikaApis();
        Redis::shouldReceive('incr')->andReturn(1);
        Redis::shouldReceive('expire')->andReturn(true);
        Redis::shouldReceive('setex')->andReturn(true);

        Sanctum::actingAs($this->admin);

        $this->postJson("/api/admin/payment-repositories/{$this->repo->id}/test-order", [
            'amount' => 50000,
            'currency' => 'IDR',
        ])->assertStatus(200);

        $project = Project::where('type', 'TEST')->firstOrFail();

        // The merchant token authenticates /api/order/*, so it must never be a
        // value that is present in the source code.
        $this->assertNotSame('test_project_token_system', $project->getValue());
        $this->assertNotSame('test_key', $project->getAttribute('key'));
        $this->assertNotSame('test_secure', $project->getAttribute('secure'));

        $this->assertSame(60, strlen((string) $project->getValue()));
        $this->assertSame(10, strlen((string) $project->getAttribute('key')));
        $this->assertSame(20, strlen((string) $project->getAttribute('secure')));
    }
}
