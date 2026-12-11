<?php

namespace App\Repository\System;

use App\Enums\UserRole;
use App\Model\Entity\User;
use App\Repository\BaseRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class UserRepository extends BaseRepository
{
    protected function modelClass(): string
    {
        return User::class;
    }

    public function findByEmail(string $email): ?User
    {
        return User::where('email', $email)->first();
    }

    public function findWithAccessRole(int|string $id): ?User
    {
        return User::with('accessRole.permissions.targets')->find($id);
    }

    public function latestPaginated(int $perPage = 10, ?string $search = null, ?string $role = null): LengthAwarePaginator
    {
        return User::with('accessRole')
            ->when($search, function ($query, string $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($role, fn ($query, string $role) => $query->where('role', $role))
            ->latest('id')
            ->paginate($perPage);
    }

    public function listNonAdmin(): Collection
    {
        return User::with('accessRole')
            ->where('role', UserRole::USER->value)
            ->orderBy('name')
            ->get();
    }

    public function createUser(array $data): User
    {
        return User::create($data);
    }
}
