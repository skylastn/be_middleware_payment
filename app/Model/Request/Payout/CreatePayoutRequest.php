<?php

namespace App\Model\Request\Payout;

use App\Enums\PaymentModeType;
use App\Enums\PayoutGateway;
use App\Http\Helper\UrlHelper;
use App\Model\Request\BaseRequest;
use Illuminate\Validation\Rule;

class CreatePayoutRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string'],
            'gateway' => ['nullable', 'string', Rule::in(PayoutGateway::values())],
            'mode' => ['nullable', 'string', Rule::in(PaymentModeType::values())],
            'bank_details' => ['required', 'array'],
            'bank_details.bank_account' => ['required', 'string'],
            'reference' => ['nullable', 'string'],
            'callback_url' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value !== null && $value !== '' && ! UrlHelper::isPublicHttpsUrl((string) $value)) {
                        $fail('The callback_url must be a public https URL.');
                    }
                },
            ],
        ];
    }
}
