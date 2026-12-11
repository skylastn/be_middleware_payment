<?php

namespace App\Services\System;

use App\Enums\AccessResource;
use App\Model\Entity\AccessRolePermission;
use App\Model\Entity\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AccessService
{
    /**
     * @return array<string, array{scope: string, can_write: bool, repository_ids: array<int, string>, project_ids: array<int, int>}>
     */
    public function permissionsFor(?User $user): array
    {
        if ($user === null || $user->isAdmin()) {
            return [];
        }

        if (! $user->hasAccessRole()) {
            return [];
        }

        $role = $user->accessRole->loadMissing('permissions.targets');

        $permissions = [];
        foreach ($role->permissions as $permission) {
            $resource = $permission->resource;
            if (! $resource instanceof AccessResource) {
                continue;
            }

            $permissions[$resource->value] = [
                'scope' => $permission->getScope()->value,
                'can_write' => $permission->canWrite(),
                'repository_ids' => $permission->repositoryTargetIds(),
                'project_ids' => $permission->projectTargetIds(),
            ];
        }

        return $permissions;
    }

    public function canRead(?User $user, AccessResource $resource): bool
    {
        if ($user !== null && $user->isAdmin()) {
            return true;
        }

        $permission = $this->permission($user, $resource);

        return $permission !== null && ! $permission->getScope()->isNone();
    }

    public function canWrite(?User $user, AccessResource $resource): bool
    {
        if ($user !== null && $user->isAdmin()) {
            return true;
        }

        $permission = $this->permission($user, $resource);

        return $permission !== null
            && ! $permission->getScope()->isNone()
            && $permission->canWrite();
    }

    /**
     * Repository ids a user may see. Null means unrestricted (admin / scope all).
     *
     * @return array<int, string>|null
     */
    public function allowedRepositoryIds(?User $user): ?array
    {
        if ($user === null || $user->isAdmin()) {
            return null;
        }

        $permission = $this->permission($user, AccessResource::REPOSITORY);
        if ($permission === null || $permission->getScope()->isNone()) {
            return [];
        }

        if ($permission->getScope()->isAll()) {
            return null;
        }

        return $permission->repositoryTargetIds();
    }

    /**
     * Project ids a user may see. Null means unrestricted.
     *
     * @return array<int, int>|null
     */
    public function allowedProjectIds(?User $user): ?array
    {
        if ($user === null || $user->isAdmin()) {
            return null;
        }

        $permission = $this->permission($user, AccessResource::PROJECT);
        if ($permission === null || $permission->getScope()->isNone()) {
            return [];
        }

        if ($permission->getScope()->isAll()) {
            return null;
        }

        return $permission->projectTargetIds();
    }

    /**
     * Repository ids used to scope order queries: order follows the repository grant,
     * or its own targets when the order permission is selected.
     *
     * @return array<int, string>|null
     */
    public function allowedOrderRepositoryIds(?User $user): ?array
    {
        if ($user === null || $user->isAdmin()) {
            return null;
        }

        $orderPermission = $this->permission($user, AccessResource::ORDER);
        if ($orderPermission === null || $orderPermission->getScope()->isNone()) {
            return [];
        }

        if ($orderPermission->getScope()->isAll()) {
            return null;
        }

        $orderTargets = $orderPermission->repositoryTargetIds();
        if ($orderTargets !== []) {
            return $orderTargets;
        }

        $repositoryIds = $this->allowedRepositoryIds($user);
        if ($repositoryIds === null) {
            return null;
        }

        return $repositoryIds;
    }

    public function canAccessRepository(?User $user, string $repositoryId): bool
    {
        $allowed = $this->allowedRepositoryIds($user);

        return $allowed === null || in_array($repositoryId, $allowed, true);
    }

    public function canAccessOrderRepository(?User $user, string $repositoryId): bool
    {
        $allowed = $this->allowedOrderRepositoryIds($user);

        return $allowed === null || in_array($repositoryId, $allowed, true);
    }

    public function canAccessProject(?User $user, int $projectId): bool
    {
        $allowed = $this->allowedProjectIds($user);

        return $allowed === null || in_array($projectId, $allowed, true);
    }

    /**
     * Apply the order repository scope to a query.
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public function applyOrderScope(?User $user, Builder $query, string $column = 'payment_repository_id'): Builder
    {
        $allowed = $this->allowedOrderRepositoryIds($user);

        if ($allowed === null || $user?->isAdmin()) {
            return $query;
        }

        return $query->whereIn($column, $allowed);
    }

    private function permission(?User $user, AccessResource $resource): ?AccessRolePermission
    {
        if ($user === null || ! $user->hasAccessRole()) {
            return null;
        }

        return $user->permissionFor($resource);
    }
}
