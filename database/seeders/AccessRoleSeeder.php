<?php

namespace Database\Seeders;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Model\Entity\AccessRole;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\AccessRolePermissionTarget;
use App\Model\Entity\PaymentRepository;
use App\Model\Entity\Project;
use Illuminate\Database\Seeder;

class AccessRoleSeeder extends Seeder
{
    private const DEVELOPER = 'developer';

    private const TESTER = 'tester';

    public function run(): void
    {
        $developer = AccessRole::updateOrCreate(
            ['key' => self::DEVELOPER],
            [
                'name' => 'Developer',
                'description' => 'Repository, project and order access for developers.',
                'is_active' => true,
            ],
        );

        $tester = AccessRole::updateOrCreate(
            ['key' => self::TESTER],
            [
                'name' => 'Tester',
                'description' => 'UAT and read-only order access for testers.',
                'is_active' => true,
            ],
        );

        $firstRepository = PaymentRepository::query()->orderBy('id')->first();
        $firstProject = Project::query()->orderBy('id')->first();

        $this->syncPermissions($developer, [
            [AccessResource::REPOSITORY, AccessScope::SELECTED, true, $firstRepository],
            [AccessResource::PROJECT, AccessScope::SELECTED, false, null, $firstProject],
            [AccessResource::ORDER, AccessScope::SELECTED, true],
            [AccessResource::UAT, AccessScope::ALL, true],
        ]);

        $this->syncPermissions($tester, [
            [AccessResource::UAT, AccessScope::ALL, true],
            [AccessResource::ORDER, AccessScope::SELECTED, false],
            [AccessResource::REPOSITORY, AccessScope::SELECTED, false, $firstRepository],
        ]);
    }

    /**
     * @param  array<int, array{0: AccessResource, 1: AccessScope, 2: bool, 3?: PaymentRepository|null, 4?: Project|null}>  $permissions
     */
    private function syncPermissions(AccessRole $role, array $permissions): void
    {
        foreach ($permissions as $definition) {
            [$resource, $scope, $canWrite] = $definition;
            $repository = $definition[3] ?? null;
            $project = $definition[4] ?? null;

            $permission = AccessRolePermission::updateOrCreate(
                ['access_role_id' => $role->id, 'resource' => $resource->value],
                ['scope' => $scope->value, 'can_write' => $canWrite],
            );

            AccessRolePermissionTarget::where('access_role_permission_id', $permission->id)->delete();

            if ($repository !== null) {
                AccessRolePermissionTarget::create([
                    'access_role_permission_id' => $permission->id,
                    'payment_repository_id' => $repository->id,
                ]);
            }

            if ($project !== null) {
                AccessRolePermissionTarget::create([
                    'access_role_permission_id' => $permission->id,
                    'project_id' => $project->id,
                ]);
            }
        }
    }
}
