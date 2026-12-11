<?php

namespace App\Model\Request\Access;

use App\Enums\AccessResource;
use App\Enums\AccessScope;
use App\Model\Request\BaseRequest;
use Illuminate\Validation\Rule;

class SaveAccessRoleRequest extends BaseRequest
{
    public function rules(): array
    {
        $roleId = $this->route('id');

        return [
            'name' => ['required', 'string', 'max:100'],
            'key' => ['required', 'string', 'max:50', Rule::unique('access_roles', 'key')->ignore($roleId)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*.resource' => ['required', Rule::in(AccessResource::values())],
            'permissions.*.scope' => ['required', Rule::in(AccessScope::values())],
            'permissions.*.can_write' => ['sometimes', 'boolean'],
            'permissions.*.payment_repository_ids' => ['sometimes', 'array'],
            'permissions.*.payment_repository_ids.*' => ['string', 'exists:payment_repositories,id'],
            'permissions.*.project_ids' => ['sometimes', 'array'],
            'permissions.*.project_ids.*' => ['integer', 'exists:projects,id'],
        ];
    }
}
