<?php

namespace App\Model\Entity;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['key', 'value'];

    public function getValue(): string
    {
        return (string) $this->value;
    }

    public function setValue(string $value): void
    {
        $this->value = $value;
    }
}
