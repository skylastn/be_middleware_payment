<?php

namespace App\Model\Request\Auth;

use App\Model\Request\BaseRequest;

class VerifyOtpRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ];
    }
}
