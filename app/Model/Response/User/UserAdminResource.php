<?php

namespace App\Model\Response\User;

use App\Model\Response\ResponseResource;
use Illuminate\Http\Request;

class UserAdminResource extends ResponseResource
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
            'created_at' => $this->formatDate($this->created_at),
            'updated_at' => $this->formatDate($this->updated_at),
        ];
    }
}
