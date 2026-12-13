<?php

namespace App\Repository\Payment;

class SPNPayRepository
{
    public static function responseOrderFilter(object $data): array
    {
        $value['id'] = $data->id ?? '';
        $value['merchantRef'] = $data->merchantRef ?? '';
        $value['status'] = $data->status ?? '';
        $value['feePayer'] = $data->feePayer ?? '';
        $value['amount'] = $data->feePayer ?? 0;
        $value['fee'] = $data->fee ?? 0;
        $value['totalAmount'] = $data->totalAmount ?? 0;
        $value['expiredDate'] = $data->expiredDate ?? '';
        $value['additionalInfo'] = ['callback' => $data->additionalInfo->callback];

        $value = array_merge($value, self::fillEmptyResponseOrder('virtualAccount', $data));
        $value = array_merge($value, self::fillEmptyResponseOrder('qris', $data));
        $value = array_merge($value, self::fillEmptyResponseOrder('eWallet', $data));
        $value = array_merge($value, self::fillEmptyResponseOrder('retail', $data));
        $value = array_merge($value, self::fillEmptyResponseOrder('creditCard', $data));

        return $value;
    }

    public static function fillEmptyResponseOrder(string $type, object $data): array
    {
        switch ($type) {
            case 'virtualAccount':
                return [
                    'virtualAccount' => [
                        'bankCode' => $data->virtualAccount->bankCode ?? '',
                        'vaNumber' => $data->virtualAccount->vaNumber ?? '',
                        'viewName' => $data->virtualAccount->viewName ?? '',
                    ],
                ];
            case 'qris':
                return [
                    'qris' => [
                        'content' => $data->qris->content ?? '',
                        'url' => $data->qris->url ?? '',
                    ],
                ];
            case 'eWallet':
                return [
                    'eWallet' => [
                        'viewName' => $data->eWallet->viewName ?? '',
                        'channel' => $data->eWallet->channel ?? '',
                        'url' => $data->eWallet->url ?? '',
                    ],
                ];
            case 'retail':
                return [
                    'retail' => [
                        'viewName' => $data->retail->viewName ?? '',
                        'channel' => $data->retail->channel ?? '',
                        'paymentCode' => $data->retail->paymentCode ?? '',
                    ],
                ];
            case 'creditCard':
                return [
                    'creditCard' => [
                        'url' => $data->creditCard->url ?? '',
                    ],
                ];
            default:
                return [];
        }
    }
}
