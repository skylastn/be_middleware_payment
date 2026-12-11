<?php

namespace App\Model\Response\Access;

use App\Enums\AccessResource;
use App\Model\Response\ResponseResource;
use Illuminate\Http\Request;

class AccessRoleResource extends ResponseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'key' => $this->key,
            'description' => $this->description,
            'is_active' => (bool) $this->is_active,
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->map(fn ($permission) => [
                'resource' => $permission->resource instanceof AccessResource ? $permission->resource->value : (string) $permission->resource,
                'resource_label' => $permission->resource instanceof AccessResource ? $permission->resource->label() : (string) $permission->resource,
                'scope' => $permission->getScope()->value,
                'can_write' => $permission->canWrite(),
                'payment_repository_ids' => $permission->repositoryTargetIds(),
                'project_ids' => $permission->projectTargetIds(),
            ])->values()),
            'users_count' => $this->whenCounted('users'),
            'created_at' => $this->formatDate($this->created_at),
            'updated_at' => $this->formatDate($this->updated_at),
        ];
    }
}
