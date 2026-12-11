<?php

namespace App\Model\Entity;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Traits\BaseModelTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AccessRolePermission extends Model
{
    use BaseModelTrait;

    protected $table = 'access_role_permissions';

    protected $fillable = [
        'access_role_id',
        'resource',
        'scope',
        'can_write',
    ];

    protected function casts(): array
    {
        return [
            'resource' => AccessResource::class,
            'scope' => AccessScope::class,
            'can_write' => 'boolean',
        ];
    }

    public function access_role(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'access_role_id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(AccessRolePermissionTarget::class, 'access_role_permission_id');
    }

    public function getScope(): AccessScope
    {
        return $this->scope instanceof AccessScope ? $this->scope : (AccessScope::fromName($this->scope) ?? AccessScope::NONE);
    }

    public function canWrite(): bool
    {
        return (bool) $this->can_write;
    }

    /**
     * @return array<int, string>
     */
    public function repositoryTargetIds(): array
    {
        return $this->targets
            ->pluck('payment_repository_id')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<int, int>
     */
    public function projectTargetIds(): array
    {
        return $this->targets
            ->pluck('project_id')
            ->filter()
            ->unique()
            ->values()
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }
}
