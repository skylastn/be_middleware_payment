<?php

namespace Tests\Feature;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Enums\UserRole;
use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\PaymentGateway;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\User;
use Tests\Support\PaymentTestCase;

class AccessManagementApiTest extends PaymentTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Mgmt Admin',
            'email' => 'mgmt-admin-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);
    }

    protected function tearDown(): void
    {
        AccessRole::where('key', 'like', 'mgmt-%')->delete();
        User::where('email', 'like', 'mgmt-user-%')->forceDelete();
        $this->admin->forceDelete();
        parent::tearDown();
    }

    public function test_non_admin_cannot_manage_access_roles_or_users(): void
    {
        $user = User::create([
            'name' => 'Plain User',
            'email' => 'mgmt-user-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
        ]);

        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/admin/access-roles')->assertStatus(403);
        $this->getJson('/api/admin/users')->assertStatus(403);
    }

    public function test_admin_can_crud_access_role_with_permissions(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $create = $this->postJson('/api/admin/access-roles/create', [
            'name' => 'Mgmt Developer',
            'key' => 'mgmt-developer-'.uniqid(),
            'description' => 'Developer role',
            'is_active' => true,
            'permissions' => [
                ['resource' => AccessResource::REPOSITORY->value, 'scope' => AccessScope::ALL->value, 'can_write' => true],
                ['resource' => AccessResource::UAT->value, 'scope' => AccessScope::NONE->value],
            ],
        ])->assertOk()->assertJsonPath('code', 201)->json('data');

        $id = $create['id'];
        $this->assertCount(2, $create['permissions']);
        $this->assertSame('all', $create['permissions'][0]['scope']);
        $this->assertTrue($create['permissions'][0]['can_write']);

        $this->getJson("/api/admin/access-roles/{$id}")->assertOk()->assertJsonPath('data.name', 'Mgmt Developer');

        $this->putJson("/api/admin/access-roles/{$id}", [
            'name' => 'Mgmt Developer Updated',
            'key' => $create['key'],
            'permissions' => [
                ['resource' => AccessResource::ORDER->value, 'scope' => AccessScope::ALL->value, 'can_write' => false],
            ],
        ])->assertOk()->assertJsonPath('data.name', 'Mgmt Developer Updated');

        $this->assertCount(1, $this->getJson("/api/admin/access-roles/{$id}")->json('data.permissions'));

        $this->getJson('/api/admin/access-roles/options')->assertOk();

        $this->deleteJson("/api/admin/access-roles/{$id}")->assertOk();
        $this->assertNull(AccessRole::find($id));
    }

    public function test_access_role_assigned_to_user_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $role = AccessRole::create(['name' => 'Mgmt Assigned', 'key' => 'mgmt-assigned-'.uniqid(), 'is_active' => true]);
        $user = User::create([
            'name' => 'Assigned User',
            'email' => 'mgmt-user-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->deleteJson("/api/admin/access-roles/{$role->id}")
            ->assertStatus(400)
            ->assertJsonPath('status', false);

        $user->forceDelete();
    }

    public function test_admin_can_crud_user_with_sub_role(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $role = AccessRole::create(['name' => 'Mgmt Tester', 'key' => 'mgmt-tester-'.uniqid(), 'is_active' => true]);

        $email = 'mgmt-user-'.uniqid().'@example.com';
        $created = $this->postJson('/api/admin/users/create', [
            'name' => 'Managed User',
            'email' => $email,
            'password' => 'password123',
            'role' => UserRole::USER->value,
            'access_role_id' => $role->id,
        ])->assertOk()->assertJsonPath('code', 201)->json('data');

        $this->assertSame($role->id, $created['access_role_id']);
        $this->assertSame($role->key, $created['access_role']['key']);

        $this->getJson('/api/admin/users')->assertOk()
            ->assertJsonFragment(['email' => $email]);

        $this->putJson('/api/admin/users/'.$created['id'], [
            'name' => 'Managed User Updated',
            'email' => $email,
            'access_role_id' => null,
        ])->assertOk()->assertJsonPath('data.access_role_id', null);

        $this->putJson('/api/admin/users/'.$created['id'], [
            'name' => 'Managed Admin',
            'email' => $email,
            'role' => UserRole::ADMIN->value,
            'access_role_id' => $role->id,
        ])->assertOk()->assertJsonPath('data.access_role_id', null);

        $this->deleteJson('/api/admin/users/'.$created['id'])->assertOk();
    }

    public function test_user_validation_rejects_duplicate_email_and_unknown_role(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $this->postJson('/api/admin/users/create', [
            'name' => 'Dup',
            'email' => $this->admin->email,
            'password' => 'password123',
        ])->assertStatus(422)->assertJsonValidationErrors('email');

        $this->postJson('/api/admin/users/create', [
            'name' => 'Bad Role',
            'email' => 'mgmt-user-'.uniqid().'@example.com',
            'password' => 'password123',
            'access_role_id' => 999999,
        ])->assertStatus(422)->assertJsonValidationErrors('access_role_id');
    }

    public function test_update_persists_permissions_with_repository_targets(): void
    {
        $this->actingAs($this->admin, 'sanctum');

        $gateway = PaymentGateway::create(['key' => 'duitku', 'name' => 'Duitku', 'description' => 'Duitku']);
        $repository = PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'perm_target_'.uniqid(),
            'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'mk', 'duitku_mc' => 'mc'],
        ]);

        $created = $this->postJson('/api/admin/access-roles/create', [
            'name' => 'Mgmt Target Role',
            'key' => 'mgmt-target-'.uniqid(),
            'permissions' => [
                ['resource' => AccessResource::REPOSITORY->value, 'scope' => AccessScope::NONE->value],
            ],
        ])->assertOk()->json('data');

        $updated = $this->putJson("/api/admin/access-roles/{$created['id']}", [
            'name' => 'Mgmt Target Role',
            'key' => $created['key'],
            'permissions' => [
                ['resource' => AccessResource::REPOSITORY->value, 'scope' => AccessScope::SELECTED->value, 'can_write' => true, 'payment_repository_ids' => [$repository->id]],
                ['resource' => AccessResource::UAT->value, 'scope' => AccessScope::ALL->value, 'can_write' => true],
            ],
        ])->assertOk()->json('data');

        $this->assertCount(2, $updated['permissions']);

        $byResource = collect($updated['permissions'])->keyBy('resource');
        $this->assertSame('selected', $byResource['repository']['scope']);
        $this->assertTrue($byResource['repository']['can_write']);
        $this->assertSame([$repository->id], $byResource['repository']['payment_repository_ids']);
        $this->assertSame('all', $byResource['uat']['scope']);

        $repository->forceDelete();
        $gateway->forceDelete();
    }

    public function test_me_returns_access_map_for_sub_role_user_and_empty_for_admin(): void
    {
        $role = AccessRole::create(['name' => 'Me Role', 'key' => 'mgmt-me-'.uniqid(), 'is_active' => true]);
        AccessRolePermission::create([
            'access_role_id' => $role->id,
            'resource' => AccessResource::REPOSITORY->value,
            'scope' => AccessScope::ALL->value,
            'can_write' => true,
        ]);

        $user = User::create([
            'name' => 'Me User',
            'email' => 'mgmt-user-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('user.access.repository.scope', 'all')
            ->assertJsonPath('user.access.repository.can_write', true)
            ->assertJsonPath('user.access_role.name', 'Me Role');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('user.access', []);

        $user->forceDelete();
        $role->forceDelete();
    }
}
