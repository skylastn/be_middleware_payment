<?php

namespace App\Model\Entity;

use App\Traits\BaseModelTrait;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PaymentGateway extends Model
{
    use BaseModelTrait, HasUuids, SoftDeletes;

    protected $table = 'payment_gateways';

    protected $fillable = [
        'key',
        'name',
        'description',
    ];

    protected $casts = [
        'id' => 'string',
    ];

    // ------------------------------------------------------------
    // Relationships
    // ------------------------------------------------------------

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class, 'payment_gateway_id', 'id');
    }

    // ------------------------------------------------------------
    // Getter & Setter Methods (Explicit style)
    // ------------------------------------------------------------

    public function getKey(): string
    {
        return $this->key;
    }

    public function setKey(string $key): void
    {
        $this->key = strtolower($key);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): void
    {
        $this->description = $description;
    }
}
