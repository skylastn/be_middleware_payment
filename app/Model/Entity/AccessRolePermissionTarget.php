<?php

namespace App\Model\Entity;

use App\Traits\BaseModelTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccessRolePermissionTarget extends Model
{
    use BaseModelTrait;

    protected $table = 'access_role_permission_targets';

    protected $fillable = [
        'access_role_permission_id',
        'payment_repository_id',
        'project_id',
    ];

    public function permission(): BelongsTo
    {
        return $this->belongsTo(AccessRolePermission::class, 'access_role_permission_id');
    }

    public function payment_repository(): BelongsTo
    {
        return $this->belongsTo(PaymentRepository::class, 'payment_repository_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function getPaymentRepositoryId(): ?string
    {
        return $this->payment_repository_id !== null ? (string) $this->payment_repository_id : null;
    }

    public function getProjectId(): ?int
    {
        return $this->project_id !== null ? (int) $this->project_id : null;
    }
}
