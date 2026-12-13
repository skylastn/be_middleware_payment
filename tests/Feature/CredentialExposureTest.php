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
use Tests\TestCase;

/**
 * Gateway credentials and merchant project tokens used to be returned to any
 * user holding the matching read sub-role. They are now admin-only.
 */
class CredentialExposureTest extends TestCase
{
    private function userWithGrants(array $grants): User
    {
        $role = AccessRole::create(['name' => 'Grants', 'key' => 'grants-'.uniqid(), 'is_active' => true]);

        foreach ($grants as $resource => $scope) {
            AccessRolePermission::create([
                'access_role_id' => $role->id,
                'resource' => $resource,
                'scope' => $scope,
                'can_write' => true,
            ]);
        }

        return User::create([
            'name' => 'Scoped User',
            'email' => 'scoped-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::USER,
            'access_role_id' => $role->id,
        ]);
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'cred-admin-'.uniqid().'@example.com',
            'password' => bcrypt('password'),
            'role' => UserRole::ADMIN,
        ]);
    }

    private function repository(): PaymentRepository
    {
        $gateway = PaymentGateway::firstOrCreate(
            ['key' => 'duitku'],
            ['name' => 'Duitku', 'description' => 'Duitku'],
        );

        return PaymentRepository::create([
            'payment_gateway_id' => $gateway->id,
            'key' => 'cred_repo_'.uniqid(),
            'mode' => PaymentModeType::sandbox->value,
            'value' => ['duitku_mk' => 'super-secret-merchant-key'],
        ]);
    }

    private function project(): Project
    {
        return Project::create([
            'name' => 'Cred Project',
            'type' => 'CRD',
            'slug' => 'duitku',
            'key' => 'project-key-value',
            'secure' => 'project-secure-value',
            'value' => 'merchant-token-value',
            'callback' => 'https://example.com/callback',
        ]);
    }

    public function test_repository_credentials_are_hidden_from_scoped_users(): void
    {
        $repository = $this->repository();
        $user = $this->userWithGrants([AccessResource::REPOSITORY->value => AccessScope::ALL->value]);

        $this->actingAs($user, 'sanctum');

        $row = collect($this->getJson('/api/admin/payment-repositories')->assertOk()->json('data'))
            ->firstWhere('id', $repository->id);

        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('value', $row);

        $detail = $this->getJson('/api/admin/payment-repositories/'.$repository->id)->assertOk()->json('data');
        $this->assertArrayNotHasKey('value', $detail);
    }

    public function test_repository_credentials_are_visible_to_admins(): void
    {
        $repository = $this->repository();

        $this->actingAs($this->admin(), 'sanctum');

        $detail = $this->getJson('/api/admin/payment-repositories/'.$repository->id)->assertOk()->json('data');
        $this->assertSame('super-secret-merchant-key', $detail['value']['duitku_mk']);
    }

    public function test_scoped_users_cannot_update_a_repository(): void
    {
        $repository = $this->repository();
        $user = $this->userWithGrants([AccessResource::REPOSITORY->value => AccessScope::ALL->value]);

        $this->actingAs($user, 'sanctum');

        $this->putJson('/api/admin/payment-repositories/'.$repository->id, [
            'payment_gateway_id' => $repository->payment_gateway_id,
            'key' => $repository->key,
            'mode' => 'sandbox',
            'value' => ['duitku_mk' => 'tampered'],
        ])->assertStatus(403);

        $this->assertSame('super-secret-merchant-key', $repository->fresh()->getValue()['duitku_mk']);
    }

    public function test_project_credentials_are_hidden_from_scoped_users(): void
    {
        $project = $this->project();
        $user = $this->userWithGrants([AccessResource::PROJECT->value => AccessScope::ALL->value]);

        $this->actingAs($user, 'sanctum');

        $row = collect($this->getJson('/api/admin/projects')->assertOk()->json('data'))
            ->firstWhere('id', $project->id);

        $this->assertNotNull($row);
        $this->assertArrayNotHasKey('value', $row);
        $this->assertArrayNotHasKey('key', $row);
        $this->assertArrayNotHasKey('secure', $row);

        $detail = $this->getJson('/api/admin/projects/'.$project->id)->assertOk()->json('data');
        $this->assertArrayNotHasKey('value', $detail);
        $this->assertArrayNotHasKey('key', $detail);
        $this->assertArrayNotHasKey('secure', $detail);
    }

    public function test_project_credentials_are_visible_to_admins(): void
    {
        $project = $this->project();

        $this->actingAs($this->admin(), 'sanctum');

        $detail = $this->getJson('/api/admin/projects/'.$project->id)->assertOk()->json('data');
        $this->assertSame('merchant-token-value', $detail['value']);
        $this->assertSame('project-key-value', $detail['key']);
        $this->assertSame('project-secure-value', $detail['secure']);
    }
}
