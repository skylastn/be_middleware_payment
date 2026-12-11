<?php

namespace App\Model\Entity;

use App\Enums\AccessResource;
use App\Traits\BaseModelTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccessRole extends Model
{
    use BaseModelTrait;

    protected $table = 'access_roles';

    protected $fillable = [
        'name',
        'key',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(AccessRolePermission::class, 'access_role_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'access_role_id');
    }

    public function getKeyValue(): string
    {
        return (string) $this->key;
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function permissionFor(AccessResource $resource): ?AccessRolePermission
    {
        return $this->permissions->first(
            fn (AccessRolePermission $permission): bool => $permission->resource === $resource
        );
    }
}
