<?php

namespace App\Model\Response\Project;

use App\Model\Entity\Project;
use App\Model\Response\ResponseResource;
use Illuminate\Http\Request;

class ProjectResource extends ResponseResource
{
    /**
     * Credentials are opt-in: the merchant Token authenticates against
     * projects.value, so callers must explicitly ask for them (admins only).
     */
    public function __construct(Project $resource, private bool $includeCredentials = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'type' => $this->type,
            'slug' => $this->slug?->value ?? $this->slug,
            'callback' => $this->callback,
            'key' => $this->when($this->includeCredentials, fn () => $this->resource->getAttribute('key')),
            'secure' => $this->when($this->includeCredentials, fn () => $this->resource->getAttribute('secure')),
            'value' => $this->when($this->includeCredentials, fn () => $this->resource->getAttribute('value')),
            'created_at' => $this->formatDate($this->created_at),
            'updated_at' => $this->formatDate($this->updated_at),
        ];
    }
}
