<?php

namespace App\Model\Request\Auth;

use App\Model\Request\BaseRequest;

class RequestOtpRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'email'],
        ];
    }
}
