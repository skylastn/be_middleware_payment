<?php

namespace App\Model\Response\Auth;

use App\Model\Entity\User;
use App\Model\Response\ResponseResource;
use App\Services\System\AccessService;
use Illuminate\Http\Request;

class UserResource extends ResponseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role?->value ?? $this->role,
            'access_role_id' => $this->access_role_id,
            'access_role' => $this->whenLoaded('accessRole', fn () => $this->accessRole ? [
                'id' => $this->accessRole->id,
                'name' => $this->accessRole->name,
                'key' => $this->accessRole->key,
                'is_active' => $this->accessRole->isActive(),
            ] : null),
            'access' => $this->accessMap(),
            'created_at' => $this->formatDate($this->created_at),
            'updated_at' => $this->formatDate($this->updated_at),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function accessMap(): array
    {
        $user = $this->resource;

        if (! $user instanceof User || $user->isAdmin()) {
            return [];
        }

        $permissions = app(AccessService::class)->permissionsFor($user);

        $map = [];
        foreach ($permissions as $resource => $permission) {
            $map[$resource] = [
                'resource' => $resource,
                'scope' => $permission['scope'],
                'can_write' => $permission['can_write'],
                'repository_ids' => $permission['repository_ids'],
                'project_ids' => $permission['project_ids'],
            ];
        }

        return $map;
    }
}
