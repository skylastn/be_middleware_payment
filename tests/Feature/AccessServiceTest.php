<?php

namespace Tests\Feature;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Enums\PaymentModeType;
use App\Enums\UserRole;
use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\AccessRolePermissionTarget;
use App\Model\Entity\Order;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\User;
use App\Services\System\AccessService;
use Tests\Support\PaymentTestCase;

class AccessServiceTest extends PaymentTestCase
{
    private AccessService $service;

    private PaymentRepository $repoA;

    private PaymentRepository $repoB;

    private PaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new AccessService;
        $this->gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);
        $this->repoA = $this->makeRepository('access_repo_a');
        $this->repoB = $this->makeRepository('access_repo_b');
    }

    protected function tearDown(): void
    {
        Order::whereIn('payment_repository_id', [$this->repoA->id, $this->repoB->id])->delete();
        $this->repoA->forceDelete();
        $this->repoB->forceDelete();
        $this->gateway->forceDelete();
        AccessRole::query()->where('key', 'like', 'test-role-%')->delete();
        parent::tearDown();
    }

    public function test_admin_bypasses_every_check(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'a@example.com', 'role' => UserRole::ADMIN]);

        foreach (AccessResource::cases() as $resource) {
            $this->assertTrue($this->service->canRead($admin, $resource));
            $this->assertTrue($this->service->canWrite($admin, $resource));
        }

        $this->assertNull($this->service->allowedRepositoryIds($admin));
        $this->assertNull($this->service->allowedOrderRepositoryIds($admin));
    }

    public function test_user_without_role_cannot_access_anything(): void
    {
        $user = $this->makeUser(null);

        $this->assertFalse($this->service->canRead($user, AccessResource::ORDER));
        $this->assertFalse($this->service->canWrite($user, AccessResource::ORDER));
        $this->assertSame([], $this->service->allowedRepositoryIds($user));
        $this->assertSame([], $this->service->allowedOrderRepositoryIds($user));
    }

    public function test_selected_scope_limits_repositories_and_orders(): void
    {
        $role = $this->makeRole([
            [AccessResource::REPOSITORY, AccessScope::SELECTED, false, [$this->repoA->id]],
            [AccessResource::ORDER, AccessScope::SELECTED, true, []],
        ]);
        $user = $this->makeUser($role);

        $this->assertTrue($this->service->canRead($user, AccessResource::REPOSITORY));
        $this->assertFalse($this->service->canWrite($user, AccessResource::REPOSITORY));
        $this->assertTrue($this->service->canWrite($user, AccessResource::ORDER));

        $this->assertSame([$this->repoA->id], $this->service->allowedRepositoryIds($user));
        $this->assertSame([$this->repoA->id], $this->service->allowedOrderRepositoryIds($user));
        $this->assertTrue($this->service->canAccessRepository($user, $this->repoA->id));
        $this->assertFalse($this->service->canAccessRepository($user, $this->repoB->id));

        $this->makeOrder('ACC-ORDER-1', $this->repoA);
        $this->makeOrder('ACC-ORDER-2', $this->repoB);

        $references = $this->service
            ->applyOrderScope($user, Order::query())
            ->pluck('reference')
            ->all();

        $this->assertSame(['ACC-ORDER-1'], $references);
    }

    public function test_all_scope_is_unrestricted_and_none_scope_denies(): void
    {
        $allRole = $this->makeRole([
            [AccessResource::REPOSITORY, AccessScope::ALL, false, []],
            [AccessResource::ORDER, AccessScope::ALL, false, []],
            [AccessResource::UAT, AccessScope::NONE, false, []],
        ]);
        $user = $this->makeUser($allRole);

        $this->assertNull($this->service->allowedRepositoryIds($user));
        $this->assertNull($this->service->allowedOrderRepositoryIds($user));
        $this->assertTrue($this->service->canRead($user, AccessResource::REPOSITORY));
        $this->assertFalse($this->service->canRead($user, AccessResource::UAT));

        $this->makeOrder('ACC-ORDER-3', $this->repoA);
        $this->makeOrder('ACC-ORDER-4', $this->repoB);

        $this->assertCount(2, $this->service->applyOrderScope($user, Order::query())->get());
    }

    public function test_selected_scope_without_targets_grants_nothing(): void
    {
        $role = $this->makeRole([
            [AccessResource::REPOSITORY, AccessScope::SELECTED, false, []],
            [AccessResource::ORDER, AccessScope::SELECTED, false, []],
        ]);
        $user = $this->makeUser($role);

        $this->assertSame([], $this->service->allowedRepositoryIds($user));
        $this->assertSame([], $this->service->allowedOrderRepositoryIds($user));
    }

    public function test_permissions_for_returns_resolved_map(): void
    {
        $role = $this->makeRole([
            [AccessResource::PROJECT, AccessScope::SELECTED, true, []],
            [AccessResource::UAT, AccessScope::ALL, true, []],
        ]);
        $user = $this->makeUser($role);

        $permissions = $this->service->permissionsFor($user);

        $this->assertArrayHasKey('project', $permissions);
        $this->assertSame('selected', $permissions['project']['scope']);
        $this->assertTrue($permissions['project']['can_write']);
        $this->assertSame('all', $permissions['uat']['scope']);
        $this->assertArrayNotHasKey('order', $permissions);
        $this->assertSame([], $this->service->permissionsFor(new User(['role' => UserRole::ADMIN])));
    }

    /**
     * @param  array<int, array{0: AccessResource, 1: AccessScope, 2: bool, 3: array<int, string>}>  $permissions
     */
    private function makeRole(array $permissions): AccessRole
    {
        $role = AccessRole::create([
            'name' => 'Test Role',
            'key' => 'test-role-'.uniqid(),
            'is_active' => true,
        ]);

        foreach ($permissions as [$resource, $scope, $canWrite, $repositoryIds]) {
            $permission = AccessRolePermission::create([
                'access_role_id' => $role->id,
                'resource' => $resource->value,
                'scope' => $scope->value,
                'can_write' => $canWrite,
            ]);

            foreach ($repositoryIds as $repositoryId) {
                AccessRolePermissionTarget::create([
                    'access_role_permission_id' => $permission->id,
                    'payment_repository_id' => $repositoryId,
                ]);
            }
        }

        return $role;
    }

    private function makeUser(?AccessRole $role): User
    {
        $user = User::create([
            'name' => 'Access User',
            'email' => 'access-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role?->id,
        ]);

        return $user->load('accessRole.permissions.targets');
    }

    private function makeRepository(string $key): PaymentRepository
    {
        return PaymentRepository::create([
            'payment_gateway_id' => $this->gateway->id,
            'key' => $key.'_'.uniqid(),
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
    }

    private function makeOrder(string $reference, PaymentRepository $repository): Order
    {
        return Order::create([
            'id' => date('Ymd').'-'.random_int(10000, 99999),
            'reference' => $reference,
            'type' => 'ACC',
            'mode' => PaymentModeType::sandbox->value,
            'payment_repository_id' => $repository->id,
            'amount' => 1000,
            'status' => 'PENDING',
        ]);
    }
}
