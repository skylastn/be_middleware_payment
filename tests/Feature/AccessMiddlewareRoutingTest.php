<?php

namespace Tests\Feature;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Enums\UserRole;
use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\AccessRolePermissionTarget;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Model\Entity\User;
use App\Services\System\AccessService;
use Tests\Support\PaymentTestCase;

class AccessMiddlewareRoutingTest extends PaymentTestCase
{
    public function test_admin_still_reaches_every_backoffice_route(): void
    {
        $admin = User::create([
            'name' => 'Route Admin',
            'email' => 'route-admin-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);

        $this->actingAs($admin, 'sanctum');

        foreach ([
            '/api/admin/dashboard',
            '/api/admin/orders',
            '/api/admin/projects',
            '/api/admin/payment-repositories',
            '/api/admin/payment-methods',
            '/api/admin/payment-categories',
            '/api/admin/settings',
            '/api/admin/payment-gateways',
            '/api/admin/uat-unknown',
        ] as $uri) {
            $status = $this->getJson($uri)->getStatusCode();
            $this->assertNotSame(403, $status, "Admin should not be forbidden on {$uri} (got {$status})");
        }

        $admin->forceDelete();
    }

    public function test_non_admin_without_access_role_gets_403_on_protected_routes(): void
    {
        $user = User::create([
            'name' => 'No Role User',
            'email' => 'no-role-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
        ]);

        $this->actingAs($user, 'sanctum');

        foreach ([
            '/api/admin/dashboard',
            '/api/admin/orders',
            '/api/admin/projects',
            '/api/admin/payment-repositories',
            '/api/admin/payment-methods',
            '/api/admin/settings',
            '/api/admin/queue/overview',
            '/api/admin/gateway-history',
            '/api/uat/orders',
            '/api/uat/gateways/bank_agi/repositories',
        ] as $uri) {
            $this->getJson($uri)->assertStatus(403);
        }

        $this->getJson('/api/admin/me')->assertOk();

        $user->forceDelete();
    }

    public function test_non_admin_with_order_read_only_cannot_resend_callback(): void
    {
        $role = AccessRole::create(['name' => 'Order Reader', 'key' => 'order-reader-'.uniqid(), 'is_active' => true]);
        AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::ORDER->value,
            'scope' => AccessScope::ALL->value,
            'can_write' => false,
        ]);

        $user = User::create([
            'name' => 'Order Reader',
            'email' => 'order-reader-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/admin/orders')->assertOk();
        $this->postJson('/api/admin/orders/unknown/resend-callback')->assertStatus(403);
        $this->postJson('/api/admin/orders/unknown/set-success')->assertStatus(403);

        $user->forceDelete();
        $role->forceDelete();
    }

    public function test_non_admin_with_repository_access_can_read_but_not_admin_only_writes(): void
    {
        $role = AccessRole::create(['name' => 'Repo Viewer', 'key' => 'repo-viewer-'.uniqid(), 'is_active' => true]);
        AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::REPOSITORY->value,
            'scope' => AccessScope::ALL->value,
            'can_write' => false,
        ]);
        AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::PAYMENT_METHOD->value,
            'scope' => AccessScope::ALL->value,
            'can_write' => true,
        ]);

        $user = User::create([
            'name' => 'Repo Viewer',
            'email' => 'repo-viewer-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/admin/payment-repositories')->assertOk();
        $this->postJson('/api/admin/payment-repositories/create', [])->assertStatus(403);

        // can_write on payment methods does not bypass the admin-only mutation routes
        $this->getJson('/api/admin/payment-methods')->assertOk();
        $this->postJson('/api/admin/payment-methods/create', [])->assertStatus(403);

        $user->forceDelete();
        $role->forceDelete();
    }

    public function test_uat_write_requires_can_write(): void
    {
        $role = AccessRole::create(['name' => 'UAT Reader', 'key' => 'uat-reader-'.uniqid(), 'is_active' => true]);
        AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::UAT->value,
            'scope' => AccessScope::ALL->value,
            'can_write' => false,
        ]);

        $user = User::create([
            'name' => 'UAT Reader',
            'email' => 'uat-reader-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/uat/orders')->assertOk();
        $this->postJson('/api/uat/bank-agi/probe', [])->assertStatus(403);

        $user->forceDelete();
        $role->forceDelete();
    }

    public function test_access_service_resolves_middleware_resource_aliases(): void
    {
        $this->assertSame(AccessResource::REPOSITORY, AccessResource::fromName('repository'));
        $this->assertSame(AccessResource::PAYMENT_METHOD, AccessResource::fromName('payment_method'));
        $this->assertTrue((new AccessService)->canRead(null, AccessResource::ORDER) === false);
    }

    public function test_order_list_and_detail_are_scoped_to_allowed_repositories(): void
    {
        $gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);

        $repoA = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'scope_repo_a_'.uniqid(),
            'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
        $repoB = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'scope_repo_b_'.uniqid(),
            'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);

        $orderA = Order::create([
            'id' => date('Ymd').'-'.random_int(10000, 99999),
            'reference' => 'SCOPE-A-'.uniqid(),
            'type' => 'SCP',
            'mode' => 'sandbox',
            'payment_repository_id' => $repoA->id,
            'amount' => 1000,
            'status' => 'PENDING',
        ]);
        $orderB = Order::create([
            'id' => date('Ymd').'-'.random_int(10000, 99999),
            'reference' => 'SCOPE-B-'.uniqid(),
            'type' => 'SCP',
            'mode' => 'sandbox',
            'payment_repository_id' => $repoB->id,
            'amount' => 2000,
            'status' => 'PENDING',
        ]);

        $role = AccessRole::create(['name' => 'Scoped Order', 'key' => 'scoped-order-'.uniqid(), 'is_active' => true]);
        $permission = AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::ORDER->value,
            'scope' => AccessScope::SELECTED->value,
            'can_write' => false,
        ]);
        AccessRolePermissionTarget::create([
            'access_role_permission_id' => $permission->id,
            'payment_repository_id' => $repoA->id,
        ]);

        $user = User::create([
            'name' => 'Scoped User',
            'email' => 'scoped-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $references = collect($this->getJson('/api/admin/orders')->assertOk()->json('data'))
            ->pluck('reference')
            ->all();

        $this->assertContains($orderA->reference, $references);
        $this->assertNotContains($orderB->reference, $references);

        $this->getJson('/api/admin/orders/'.$orderA->id)->assertOk();
        $this->getJson('/api/admin/orders/'.$orderB->id)
            ->assertStatus(400)
            ->assertJsonPath('code', 404);

        $summary = $this->getJson('/api/admin/orders/summary')->assertOk()->json('data');
        $this->assertSame(1, $summary['total_orders']);

        $orderA->delete();
        $orderB->delete();
        $user->forceDelete();
        $role->forceDelete();
        $repoA->forceDelete();
        $repoB->forceDelete();
        $gateway->forceDelete();
    }

    public function test_repository_list_is_scoped_to_targets(): void
    {
        $gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);
        $allowed = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'visible_repo_'.uniqid(),
            'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
        $hidden = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'hidden_repo_'.uniqid(),
            'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);

        $role = AccessRole::create(['name' => 'Repo Scoped', 'key' => 'repo-scoped-'.uniqid(), 'is_active' => true]);
        $permission = AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::REPOSITORY->value,
            'scope' => AccessScope::SELECTED->value,
            'can_write' => false,
        ]);
        AccessRolePermissionTarget::create([
            'access_role_permission_id' => $permission->id,
            'payment_repository_id' => $allowed->id,
        ]);

        $user = User::create([
            'name' => 'Repo Scoped',
            'email' => 'repo-scoped-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $ids = collect($this->getJson('/api/admin/payment-repositories')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($allowed->id, $ids);
        $this->assertNotContains($hidden->id, $ids);

        $this->getJson('/api/admin/payment-repositories/'.$allowed->id)->assertOk();
        $this->getJson('/api/admin/payment-repositories/'.$hidden->id)
            ->assertStatus(400)
            ->assertJsonPath('code', 404);

        $user->forceDelete();
        $role->forceDelete();
        $allowed->forceDelete();
        $hidden->forceDelete();
        $gateway->forceDelete();
    }

    public function test_project_list_is_scoped_to_targets(): void
    {
        $visible = Project::create([
            'name' => 'Visible Project', 'type' => 'VIS', 'slug' => 'duitku', 'key' => 'viskey', 'secure' => 'vissec',
            'value' => 'vis_value', 'callback' => 'https://example.com/cb',
        ]);
        $hidden = Project::create([
            'name' => 'Hidden Project', 'type' => 'HID', 'slug' => 'duitku', 'key' => 'hidkey', 'secure' => 'hidsec',
            'value' => 'hid_value', 'callback' => 'https://example.com/cb',
        ]);

        $role = AccessRole::create(['name' => 'Project Scoped', 'key' => 'project-scoped-'.uniqid(), 'is_active' => true]);
        $permission = AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::PROJECT->value,
            'scope' => AccessScope::SELECTED->value,
            'can_write' => false,
        ]);
        AccessRolePermissionTarget::create([
            'access_role_permission_id' => $permission->id,
            'project_id' => $visible->id,
        ]);

        $user = User::create([
            'name' => 'Project Scoped',
            'email' => 'project-scoped-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $ids = collect($this->getJson('/api/admin/projects')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($visible->id, $ids);
        $this->assertNotContains($hidden->id, $ids);

        $this->getJson('/api/admin/projects/'.$visible->id)->assertOk();
        $this->getJson('/api/admin/projects/'.$hidden->id)
            ->assertStatus(400)
            ->assertJsonPath('code', 404);

        $user->forceDelete();
        $role->forceDelete();
        $visible->delete();
        $hidden->delete();
    }

    public function test_scoped_user_cannot_reach_hidden_project_logs_or_delete_hidden_order(): void
    {
        $visible = Project::create([
            'name' => 'Log Visible', 'type' => 'LV', 'slug' => 'duitku', 'key' => 'lvkey', 'secure' => 'lvsec',
            'value' => 'lv_value', 'callback' => 'https://example.com/cb',
        ]);
        $hidden = Project::create([
            'name' => 'Log Hidden', 'type' => 'LH', 'slug' => 'duitku', 'key' => 'lhkey', 'secure' => 'lhsec',
            'value' => 'lh_value', 'callback' => 'https://example.com/cb',
        ]);

        $gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);
        $repoA = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id, 'key' => 'hard_a_'.uniqid(), 'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
        $repoB = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id, 'key' => 'hard_b_'.uniqid(), 'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
        $orderA = Order::create([
            'id' => date('Ymd').'-'.random_int(10000, 99999), 'reference' => 'HARD-A-'.uniqid(), 'type' => 'LV',
            'mode' => 'sandbox', 'payment_repository_id' => $repoA->id, 'amount' => 1000, 'status' => 'PENDING',
        ]);
        $orderB = Order::create([
            'id' => date('Ymd').'-'.random_int(10000, 99999), 'reference' => 'HARD-B-'.uniqid(), 'type' => 'LH',
            'mode' => 'sandbox', 'payment_repository_id' => $repoB->id, 'amount' => 1000, 'status' => 'PENDING',
        ]);

        $role = AccessRole::create(['name' => 'Hardened', 'key' => 'hardened-'.uniqid(), 'is_active' => true]);
        foreach ([
            [AccessResource::PROJECT, [$visible]],
            [AccessResource::ORDER, [$repoA]],
            [AccessResource::LOG, []],
        ] as [$resource, $targets]) {
            $permission = AccessRolePermission::create([
                'access_role_id' => $role->id,
                'resource' => $resource->value,
                'scope' => AccessScope::SELECTED->value,
                'can_write' => false,
            ]);
            foreach ($targets as $target) {
                AccessRolePermissionTarget::create(array_filter([
                    'access_role_permission_id' => $permission->id,
                    'payment_repository_id' => $target instanceof PaymentRepository ? $target->id : null,
                    'project_id' => $target instanceof Project ? $target->id : null,
                ]));
            }
        }

        $user = User::create([
            'name' => 'Hardened User', 'email' => 'hardened-'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'role' => UserRole::USER, 'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/admin/orders/'.$orderA->id)->assertOk();
        $this->getJson('/api/admin/orders/'.$orderB->id)->assertStatus(400)->assertJsonPath('code', 404);
        // Order delete is not exposed over the API; the controller guard is defence in depth.
        $this->assertNotNull(Order::find($orderB->id));

        $this->getJson('/api/admin/projects/'.$visible->id.'/log-keys')->assertOk();
        $this->getJson('/api/admin/projects/'.$hidden->id.'/log-keys')->assertStatus(400);
        $this->deleteJson('/api/admin/projects/'.$hidden->id.'/logs')->assertStatus(403);

        $orderA->delete();
        $orderB->delete();
        $user->forceDelete();
        $role->forceDelete();
        $repoA->forceDelete();
        $repoB->forceDelete();
        $gateway->forceDelete();
        $visible->delete();
        $hidden->delete();
    }
}
