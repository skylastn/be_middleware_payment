<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Interface\RedisServiceInterface;
use App\Mail\AdminOtpMail;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\Project;
use App\Model\Entity\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
// use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_root_redirects_to_dashboard(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/dashboard');
    }

    public function test_login_page_returns_a_successful_response(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('backoffice-root');
    }

    public function test_admin_can_request_and_verify_login_otp(): void
    {
        Mail::fake();

        $email = 'token-admin-'.uniqid().'@example.com';
        $admin = User::query()->create([
            'name' => 'Token Admin',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => UserRole::ADMIN,
        ]);

        try {
            $this->postJson('/api/login/request-otp', ['email' => $email])
                ->assertStatus(200)
                ->assertJsonStructure(['message', 'email', 'expires_at', 'ttl_minutes']);

            Mail::assertSent(AdminOtpMail::class);

            $code = $this->latestOtpCode();

            $this->postJson('/api/login/verify-otp', ['email' => $email, 'code' => $code])
                ->assertStatus(200)
                ->assertJsonStructure(['token', 'user' => ['name', 'email'], 'expires_at']);
        } finally {
            $admin->tokens()->delete();
            app(RedisServiceInterface::class)->del('admin_otp:admin_login:'.$email);
            $admin->delete();
        }
    }

    public function test_admin_can_view_dashboard(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        $response = $this->get('/dashboard');

        $response->assertStatus(200);
        $response->assertSee('backoffice-root');
    }

    public function test_admin_can_load_dashboard_data_api(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/dashboard')
            ->assertStatus(200)
            ->assertJsonStructure([
                'summary' => [
                    'orders',
                    'paidOrders',
                    'pendingOrders',
                    'failedOrders',
                    'projects',
                    'paymentGateways',
                    'paymentRepositories',
                    'paymentMethods',
                ],
                'statusCounts',
                'statusMix' => ['success', 'pending', 'failedExpired', 'successDeg', 'pendingDeg'],
                'modeCounts',
                'recentOrders',
                'projects',
                'repositories',
                'updatedAt',
            ]);
    }

    public function test_only_admin_can_view_log_viewer(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        $user = new User([
            'name' => 'Test User',
            'email' => 'user@example.com',
            'role' => UserRole::USER,
        ]);
        $user->id = 2;

        $this->actingAs($admin)
            ->get('/log-viewer')
            ->assertStatus(200);

        $this->actingAs($user)
            ->get('/log-viewer')
            ->assertForbidden();
    }

    public function test_log_viewer_accepts_plaintext_cookie_and_syncs_from_bearer(): void
    {
        $admin = User::create([
            'name' => 'Test Admin Log',
            'email' => 'lv-cookie-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);

        $plainToken = $admin->createToken('backoffice', ['*'], now()->addHour())->plainTextToken;

        // Calling API with Bearer token queues unencrypted log_viewer_token cookie.
        $bearerResponse = $this->withHeader('Authorization', 'Bearer '.$plainToken)
            ->getJson('/log-viewer/api/files');
        $bearerResponse->assertStatus(200);
        $bearerResponse->assertPlainCookie('log_viewer_token', $plainToken);

        // Plain (unencrypted) cookie authenticates log-viewer API routes without EncryptCookies failing.
        $this->withUnencryptedCookie('log_viewer_token', $plainToken)
            ->getJson('/log-viewer/api/files')
            ->assertStatus(200);

        // Web logout reads the plain cookie and revokes the token.
        $this->withUnencryptedCookie('log_viewer_token', $plainToken)
            ->post('/logout')
            ->assertRedirect('/login');
        $this->assertNull(\Laravel\Sanctum\PersonalAccessToken::findToken($plainToken));

        $admin->delete();
    }

    public function test_admin_can_view_resource_tabs(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        $this->get('/admin/orders')
            ->assertStatus(200)
            ->assertSee('backoffice-root')
            ->assertDontSee('Create Order');

        $this->get('/admin/projects/create')
            ->assertStatus(200)
            ->assertSee('backoffice-root')
            ->assertDontSee('data-readonly-field="key"', false)
            ->assertDontSee('data-readonly-field="secure"', false)
            ->assertDontSee('data-readonly-field="value"', false);
    }

    public function test_admin_edit_links_use_primary_keys(): void
    {
        $admin = User::create([
            'name' => 'Test Admin',
            'email' => 'edit-links-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);

        $project = Project::create([
            'name' => 'Edit Link Project',
            'type' => 'EDT',
            'slug' => 'duitku',
            'key' => 'editkey',
            'secure' => 'editsec',
            'value' => 'edit_value',
            'callback' => 'https://example.com/callback',
        ]);

        $gateway = PaymentGateway::firstOrCreate(
            ['key' => 'duitku'],
            ['name' => 'Duitku', 'description' => 'Duitku']
        );

        $this->actingAs($admin);

        $this->get('/admin/projects/'.$project->getAttribute($project->getKeyName()).'/edit')
            ->assertStatus(200)
            ->assertSee('backoffice-root');

        $this->get('/admin/payment-gateways/'.$gateway->getAttribute($gateway->getKeyName()).'/edit')
            ->assertStatus(200)
            ->assertSee('backoffice-root');

        $project->delete();
        $admin->forceDelete();
    }

    public function test_admin_project_create_generates_credentials(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        $type = 'TEST'.uniqid();

        try {
            Sanctum::actingAs($admin);

            $this->postJson('/api/admin/projects/create', [
                'name' => 'Generated Credential Test',
                'type' => $type,
                'slug' => 'duitku',
                'callback' => 'https://example.com/callback',
            ])
                ->assertStatus(200);

            $project = Project::query()->where('type', $type)->firstOrFail();

            $this->assertSame(10, strlen($project->key));
            $this->assertSame(20, strlen($project->secure));
            $this->assertSame(60, strlen($project->value));
            $this->assertTrue(Schema::hasTable('z__log__'.$project->id));
        } finally {
            $project = Project::query()->where('type', $type)->first();
            if ($project) {
                Schema::dropIfExists('z__log__'.$project->id);
                Schema::dropIfExists('log__'.$project->id);
                $project->delete();
            }
        }
    }

    public function test_admin_can_sync_missing_project_log_tables(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        $project = Project::query()->create([
            'name' => 'Missing Log Test',
            'type' => 'LOG'.uniqid(),
            'slug' => 'duitku',
            'callback' => 'https://example.com/callback',
            'key' => 'logkey',
            'secure' => 'logsecurevalue',
            'value' => 'logtokenvalue',
        ]);

        try {
            Schema::dropIfExists('z__log__'.$project->id);
            Schema::dropIfExists('log__'.$project->id);
            $this->assertFalse(Schema::hasTable('z__log__'.$project->id));

            Sanctum::actingAs($admin);

            $response = $this->postJson('/api/admin/projects/sync-missing-log')
                ->assertStatus(200)
                ->assertJsonPath('status', true);

            $this->assertTrue(Schema::hasTable('z__log__'.$project->id));
            $this->assertContains('z__log__'.$project->id, $response->json('data.tables'));
        } finally {
            Schema::dropIfExists('z__log__'.$project->id);
            Schema::dropIfExists('log__'.$project->id);
            $project->delete();
        }
    }

    public function test_admin_project_credentials_are_not_editable_from_ui(): void
    {
        $admin = new User([
            'name' => 'Test Admin',
            'email' => 'admin@example.com',
            'role' => UserRole::ADMIN,
        ]);
        $admin->id = 1;

        $project = Project::query()->create([
            'name' => 'Credential Lock Test',
            'type' => 'LOCK'.uniqid(),
            'slug' => 'duitku',
            'callback' => 'https://example.com/callback',
            'key' => 'originalkey',
            'secure' => 'originalsecurevalue',
            'value' => 'originaltokenvalue',
        ]);

        try {
            $projectId = $project->getAttribute($project->getKeyName());

            $this->get('/admin/projects/'.$projectId.'/edit')
                ->assertStatus(200)
                ->assertSee('backoffice-root');

            Sanctum::actingAs($admin);

            $this->getJson('/api/admin/projects/'.$projectId)
                ->assertStatus(200)
                ->assertSee('originalkey')
                ->assertSee('originalsecurevalue')
                ->assertSee('originaltokenvalue');

            $this->putJson('/api/admin/projects/'.$projectId, [
                'name' => 'Credential Lock Test Updated',
                'type' => $project->type,
                'slug' => 'xendit',
                'callback' => 'https://example.com/updated-callback',
                'key' => 'changedkey',
                'secure' => 'changedsecure',
                'value' => 'changedvalue',
            ])
                ->assertStatus(200);

            $project->refresh();

            $this->assertSame('originalkey', $project->key);
            $this->assertSame('originalsecurevalue', $project->secure);
            $this->assertSame('originaltokenvalue', $project->value);
        } finally {
            $project->delete();
        }
    }

    public function test_admin_can_only_view_orders_from_resource_page(): void
    {
        $admin = User::create([
            'name' => 'Test Admin',
            'email' => 'order-view-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);

        $order = $this->createTestOrder();

        $orderId = $order->getAttribute($order->getKeyName());

        $this->get('/admin/orders/'.$orderId)
            ->assertStatus(200)
            ->assertSee('backoffice-root');

        $this->get('/admin/orders/'.$orderId.'/edit')
            ->assertStatus(200)
            ->assertSee('backoffice-root');

        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/orders/'.$orderId, [])
            ->assertStatus(405);

        $order->delete();
        $admin->forceDelete();
    }

    public function test_admin_can_resend_success_order_callback(): void
    {
        $admin = User::create([
            'name' => 'Test Admin',
            'email' => 'resend-cb-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);

        $order = $this->createTestOrder('SUCCESS');

        Http::fake([
            '*' => Http::response(['ok' => true], 200),
        ]);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/orders/'.$order->getAttribute($order->getKeyName()).'/resend-callback')
            ->assertStatus(200);

        Http::assertSentCount(1);

        $order->delete();
        $admin->forceDelete();
    }

    public function test_unauthenticated_cannot_access_payment_repositories(): void
    {
        $this->getJson('/api/admin/payment-repositories')
            ->assertStatus(401);
    }

    public function test_unauthenticated_cannot_list_all_projects(): void
    {
        $this->getJson('/api/admin/projects')
            ->assertStatus(401);
    }

    public function test_unauthenticated_cannot_access_admin_orders(): void
    {
        $this->getJson('/api/admin/orders')
            ->assertStatus(401);
    }

    /**
     * The OTP code is only stored hashed, so read it from the sent mail payload.
     */
    private function createTestOrder(string $status = 'PENDING'): Order
    {
        $project = Project::create([
            'name' => 'Order Project',
            'type' => 'ORD',
            'slug' => 'duitku',
            'key' => 'ordkey',
            'secure' => 'ordsec',
            'value' => 'ord_value',
            'callback' => 'https://example.com/callback',
        ]);

        return Order::create([
            'id' => date('Ymd').'-'.random_int(10000, 99999),
            'reference' => 'TEST-'.uniqid(),
            'type' => $project->type,
            'mode' => 'sandbox',
            'amount' => 1000,
            'status' => $status,
        ]);
    }

    private function latestOtpCode(): string
    {
        $mail = Mail::sent(AdminOtpMail::class)->last();
        $this->assertNotNull($mail);

        return $mail->code;
    }
}
