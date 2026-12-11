<?php

namespace App\Services\System;

use App\Model\Entity\AccessRole;
use App\Repository\System\AccessRolePermissionRepository;
use App\Repository\System\AccessRoleRepository;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class AccessRoleService
{
    public function __construct(
        private AccessRoleRepository $roles,
        private AccessRolePermissionRepository $permissions,
    ) {}

    public function list(?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->roles->latestPaginated($perPage, $search);
    }

    public function detail(int|string $id): AccessRole
    {
        $role = $this->roles->findWithPermissions($id);
        if (! $role) {
            throw new Exception('Access Role Not Found', 404);
        }

        return $role;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): AccessRole
    {
        $role = $this->roles->createRole([
            'name' => $data['name'],
            'key' => $data['key'],
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);

        $this->permissions->syncForRole((int) $role->id, $data['permissions'] ?? []);

        return $this->detail($role->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int|string $id, array $data): AccessRole
    {
        $role = $this->detail($id);

        $role->update([
            'name' => $data['name'],
            'key' => $data['key'],
            'description' => $data['description'] ?? null,
            'is_active' => (bool) ($data['is_active'] ?? $role->isActive()),
        ]);

        if (array_key_exists('permissions', $data)) {
            $this->permissions->syncForRole((int) $role->id, $data['permissions']);
        }

        return $this->detail($role->id);
    }

    public function delete(int|string $id): bool
    {
        $role = $this->detail($id);

        if ($role->users()->exists()) {
            throw new Exception('Access Role is still assigned to users', 400);
        }

        return (bool) $role->delete();
    }

    /**
     * @return Collection<int, AccessRole>
     */
    public function options(): Collection
    {
        return $this->roles->allActive();
    }
}
