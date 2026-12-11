<?php

namespace Tests\Feature;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Enums\PaymentModeType;
use App\Enums\UserRole;
use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\AccessRolePermissionTarget;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\User;
use Tests\Support\PaymentTestCase;

class AccessRoleRelationsTest extends PaymentTestCase
{
    public function test_user_access_role_with_permissions_and_targets(): void
    {
        $role = AccessRole::create([
            'name' => 'Developer',
            'key' => 'developer',
            'is_active' => true,
        ]);

        $gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);
        $repo = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'duitku_sandbox_access_test',
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);

        $permission = AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::REPOSITORY->value,
            'scope' => AccessScope::SELECTED->value,
            'can_write' => true,
        ]);

        AccessRolePermissionTarget::create([
            'access_role_permission_id' => $permission->id,
            'payment_repository_id' => $repo->id,
        ]);

        $user = User::create([
            'name' => 'Dev User',
            'email' => 'dev-access-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $loaded = User::with('accessRole.permissions.targets')->findOrFail($user->id);

        $this->assertTrue($loaded->hasAccessRole());
        $this->assertSame('developer', $loaded->accessRole->getKeyValue());

        $resolved = $loaded->permissionFor(AccessResource::REPOSITORY);
        $this->assertNotNull($resolved);
        $this->assertSame(AccessScope::SELECTED, $resolved->getScope());
        $this->assertTrue($resolved->canWrite());
        $this->assertSame([$repo->id], $resolved->repositoryTargetIds());

        $this->assertNull($loaded->permissionFor(AccessResource::SETTING));

        $user->forceDelete();
        $role->forceDelete();
        $repo->forceDelete();
        $gateway->forceDelete();
    }

    public function test_inactive_role_is_treated_as_no_role(): void
    {
        $role = AccessRole::create([
            'name' => 'Tester',
            'key' => 'tester'.'-'.uniqid(),
            'is_active' => false,
        ]);

        $user = new User([
            'name' => 'Inactive Role User',
            'email' => 'inactive-role-'.uniqid().'@example.com',
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);
        $user->setRelation('accessRole', $role);

        $this->assertFalse($user->hasAccessRole());
        $this->assertNull($user->permissionFor(AccessResource::UAT));

        $role->forceDelete();
    }

    public function test_admin_has_no_access_role_requirement(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin-role-'.uniqid().'@example.com', 'role' => UserRole::ADMIN]);

        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($admin->hasAccessRole());
        $this->assertNull($admin->access_role_id);
    }
}
