<?php

namespace Tests\Feature;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Enums\PaymentModeType;
use App\Enums\UserRole;
use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use App\Model\Entity\User;
use App\Repository\System\AccessRolePermissionRepository;
use App\Repository\System\AccessRoleRepository;
use App\Repository\System\UserRepository;
use Tests\Support\PaymentTestCase;

class AccessRepositoriesTest extends PaymentTestCase
{
    public function test_sync_for_role_replaces_permissions_and_targets(): void
    {
        $role = AccessRole::create(['name' => 'Developer', 'key' => 'dev-'.uniqid(), 'is_active' => true]);

        $gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);
        $repoA = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'repo_a_'.uniqid(),
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
        $repoB = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'repo_b_'.uniqid(),
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);
        $project = Project::create([
            'name' => 'Access Project',
            'type' => 'ACC',
            'slug' => 'duitku',
            'key' => 'acckey',
            'secure' => 'accsec',
            'value' => 'acc_value',
            'callback' => 'https://example.com/cb',
        ]);

        $repository = new AccessRolePermissionRepository;
        $repository->syncForRole($role->id, [
            ['resource' => AccessResource::REPOSITORY->value, 'scope' => AccessScope::SELECTED->value, 'can_write' => true, 'payment_repository_ids' => [$repoA->id]],
            ['resource' => AccessResource::PROJECT->value, 'scope' => AccessScope::SELECTED->value, 'project_ids' => [$project->id]],
            ['resource' => AccessResource::UAT->value, 'scope' => AccessScope::ALL->value],
            ['resource' => 'invalid-resource', 'scope' => 'all'],
        ]);

        $loaded = AccessRole::with('permissions.targets')->findOrFail($role->id);
        $this->assertCount(3, $loaded->permissions);

        $repoPermission = $loaded->permissionFor(AccessResource::REPOSITORY);
        $this->assertNotNull($repoPermission);
        $this->assertSame(AccessScope::SELECTED, $repoPermission->getScope());
        $this->assertTrue($repoPermission->canWrite());
        $this->assertSame([$repoA->id], $repoPermission->repositoryTargetIds());

        $projectPermission = $loaded->permissionFor(AccessResource::PROJECT);
        $this->assertSame([$project->id], $projectPermission->projectTargetIds());

        $uatPermission = $loaded->permissionFor(AccessResource::UAT);
        $this->assertSame(AccessScope::ALL, $uatPermission->getScope());
        $this->assertCount(0, $uatPermission->targets);

        // Re-sync replaces the previous set: repo A target is gone, repo B is in.
        $repository->syncForRole($role->id, [
            ['resource' => AccessResource::REPOSITORY->value, 'scope' => AccessScope::SELECTED->value, 'payment_repository_ids' => [$repoB->id]],
        ]);

        $loaded = AccessRole::with('permissions.targets')->findOrFail($role->id);
        $this->assertCount(1, $loaded->permissions);
        $this->assertSame([$repoB->id], $loaded->permissionFor(AccessResource::REPOSITORY)->repositoryTargetIds());
        $this->assertSame(1, AccessRolePermission::where('access_role_id', $role->id)->count());

        $role->forceDelete();
        $repoA->forceDelete();
        $repoB->forceDelete();
        $project->delete();
        $gateway->forceDelete();
    }

    public function test_access_role_repository_finds_by_key_and_lists_active(): void
    {
        $active = AccessRole::create(['name' => 'Tester', 'key' => 'tester-'.uniqid(), 'is_active' => true]);
        $inactive = AccessRole::create(['name' => 'Inactive', 'key' => 'inactive-'.uniqid(), 'is_active' => false]);

        $repository = new AccessRoleRepository;

        $this->assertSame($active->id, $repository->findByKey($active->key)->id);
        $this->assertTrue($repository->allActive()->contains(fn ($role) => $role->id === $active->id));
        $this->assertFalse($repository->allActive()->contains(fn ($role) => $role->id === $inactive->id));

        $active->forceDelete();
        $inactive->forceDelete();
    }

    public function test_user_repository_loads_access_role_and_filters_non_admin(): void
    {
        $role = AccessRole::create(['name' => 'Developer', 'key' => 'developer'.'-'.uniqid(), 'is_active' => true]);
        $user = User::create([
            'name' => 'Repo User',
            'email' => 'repo-user-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $repository = new UserRepository;

        $this->assertSame($role->id, $repository->findWithAccessRole($user->id)->accessRole->id);
        $this->assertTrue($repository->listNonAdmin()->contains(fn ($u) => $u->id === $user->id));

        $user->forceDelete();
        $role->forceDelete();
    }
}
