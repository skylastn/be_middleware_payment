<?php

namespace App\Repository\System;

use App\Model\Entity\AccessRole;
use App\Repository\BaseRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class AccessRoleRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return AccessRole::class;
    }

    public function latestPaginated(int $perPage = 10, ?string $search = null): LengthAwarePaginator
    {
        return AccessRole::with('permissions.targets')
            ->when($search, function ($query, string $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('key', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);
    }

    public function findWithPermissions(int|string $id): ?AccessRole
    {
        return AccessRole::with('permissions.targets')->find($id);
    }

    public function findByKey(string $key): ?AccessRole
    {
        return AccessRole::where('key', $key)->first();
    }

    public function createRole(array $data): AccessRole
    {
        return AccessRole::create($data);
    }

    /**
     * @return Collection<int, AccessRole>
     */
    public function allActive(): Collection
    {
        return AccessRole::where('is_active', true)->orderBy('name')->get();
    }
}
