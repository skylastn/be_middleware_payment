<?php

namespace App\Services\System;

use App\Enums\UserRole;
use App\Model\Entity\User;
use App\Repository\System\UserRepository;
use Exception;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;

class UserService
{
    public function __construct(private UserRepository $users) {}

    public function list(?string $search, ?string $role, int $perPage): LengthAwarePaginator
    {
        return $this->users->latestPaginated($perPage, $search, $role);
    }

    public function detail(int|string $id): User
    {
        $user = $this->users->findWithAccessRole($id);
        if (! $user) {
            throw new Exception('User Not Found', 404);
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): User
    {
        $user = $this->users->createUser([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'] ?? UserRole::USER->value,
            'access_role_id' => $data['access_role_id'] ?? null,
        ]);

        return $this->detail($user->id);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(int|string $id, array $data): User
    {
        $user = $this->detail($id);

        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'] ?? $user->role?->value ?? $user->role,
            'access_role_id' => array_key_exists('access_role_id', $data) ? $data['access_role_id'] : $user->access_role_id,
        ];

        if (! empty($data['password'])) {
            $payload['password'] = Hash::make($data['password']);
        }

        $user->update($payload);

        if (($payload['role'] ?? null) === UserRole::ADMIN->value) {
            $user->forceFill(['access_role_id' => null])->save();
        }

        return $this->detail($user->id);
    }

    public function delete(int|string $id): bool
    {
        $user = $this->detail($id);

        if ($user->is(auth('sanctum')->user())) {
            throw new Exception('You cannot delete your own account', 400);
        }

        $user->tokens()->delete();

        return (bool) $user->delete();
    }
}
