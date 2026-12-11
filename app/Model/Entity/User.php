<?php

namespace App\Model\Entity;

use App\Enums\AccessResource;
use App\Enums\UserRole;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'access_role_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'role' => UserRole::class,
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::ADMIN;
    }

    /**
     * Admins always may log in; other users need an active access sub-role.
     */
    public function canAccessBackoffice(): bool
    {
        return $this->isAdmin() || $this->hasAccessRole();
    }

    public function accessRole(): BelongsTo
    {
        return $this->belongsTo(AccessRole::class, 'access_role_id');
    }

    public function hasAccessRole(): bool
    {
        return $this->access_role_id !== null && $this->accessRole?->isActive();
    }

    public function permissionFor(AccessResource $resource): ?AccessRolePermission
    {
        if (! $this->hasAccessRole()) {
            return null;
        }

        return $this->accessRole->permissions->first(
            fn (AccessRolePermission $permission): bool => $permission->resource === $resource
        );
    }
}
