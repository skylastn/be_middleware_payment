<?php

namespace App\Model\Request\User;

use App\Enums\UserRole;
use App\Model\Request\BaseRequest;
use Illuminate\Validation\Rule;

class SaveUserRequest extends BaseRequest
{
    public function rules(): array
    {
        $userId = $this->route('id');
        $isUpdate = $userId !== null;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [$isUpdate ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['sometimes', Rule::in(UserRole::values())],
            'access_role_id' => ['nullable', 'integer', 'exists:access_roles,id'],
        ];
    }
}
