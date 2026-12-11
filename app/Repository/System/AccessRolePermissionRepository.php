<?php

namespace App\Repository\System;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\AccessRolePermissionTarget;

class AccessRolePermissionRepository
{
    /**
     * Replace all permissions (and their targets) of a role.
     *
     * @param  array<int, array{resource: string, scope: string, can_write?: bool, payment_repository_ids?: array<int, string>, project_ids?: array<int, int>}>  $permissions
     */
    public function syncForRole(int $accessRoleId, array $permissions): void
    {
        $existing = AccessRolePermission::where('access_role_id', $accessRoleId)->pluck('id')->all();
        AccessRolePermissionTarget::whereIn('access_role_permission_id', $existing)->delete();
        AccessRolePermission::where('access_role_id', $accessRoleId)->delete();

        foreach ($permissions as $permission) {
            $resource = AccessResource::fromName($permission['resource'] ?? null);
            $scope = AccessScope::fromName($permission['scope'] ?? null);

            if ($resource === null || $scope === null) {
                continue;
            }

            $record = AccessRolePermission::create([
                'access_role_id' => $accessRoleId,
                'resource' => $resource->value,
                'scope' => $scope->value,
                'can_write' => (bool) ($permission['can_write'] ?? false),
            ]);

            if (! $resource->supportsTargets() || ! $scope->isSelected()) {
                continue;
            }

            $repositoryIds = $resource === AccessResource::PROJECT
                ? []
                : array_values(array_unique($permission['payment_repository_ids'] ?? []));

            $projectIds = $resource === AccessResource::PROJECT
                ? array_values(array_unique($permission['project_ids'] ?? []))
                : [];

            foreach ($repositoryIds as $repositoryId) {
                AccessRolePermissionTarget::create([
                    'access_role_permission_id' => $record->id,
                    'payment_repository_id' => $repositoryId,
                ]);
            }

            foreach ($projectIds as $projectId) {
                AccessRolePermissionTarget::create([
                    'access_role_permission_id' => $record->id,
                    'project_id' => $projectId,
                ]);
            }
        }
    }
}
