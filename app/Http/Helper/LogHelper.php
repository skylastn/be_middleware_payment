<?php

namespace App\Http\Helper;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class LogHelper
{
    private const SENSITIVE_KEYS = [
        'authorization',
        'token',
        'accesstoken',
        'access_token',
        'password',
        'secret',
        'secretkey',
        'clientsecret',
        'clientkey',
        'serverkey',
        'webhooksecret',
        'apikey',
        'apisecret',
        'signature',
        'onkey',
        'ontoken',
        'onsignature',
        'xsignature',
        'xpartnerid',
        'xexternalid',
        'client_secret',
        'bank_client_secret',
        'private_key',
        'duitku_mk',
        'duitku_mc',
        'spnpay_secretkey',
        'spnpay_token',
        'xendit_secretkey',
        'xendit_tokencallback',
        'midtrans_serverkey',
        'stripe_secretkey',
        'stripe_webhooksecret',
        'api_secret_paprika',
    ];

    public static function sendErrorLog(
        Throwable $ex,
        array $context = [],
        string $idProject = '',
        string $key = ''
    ): void {
        $error['line'] = $ex->getLine();
        $error['ip'] = LogHelper::getClientIP();
        $error['message'] = $ex->getMessage();
        $error['file'] = $ex->getFile();
        if ($context !== []) {
            $error['context'] = $context;
        }
        if (! empty($idProject)) {
            try {
                $dateNow = date('Y-m-d H:i:s');
                $dataLog['ip'] = LogHelper::getClientIP();
                $dataLog['key'] = $key;
                $dataLog['value'] = json_encode(self::redactSensitiveData($error));
                $dataLog['created_at'] = $dateNow;
                $dataLog['updated_at'] = $dateNow;
                try {
                    DB::table('z__log__'.$idProject)->insert($dataLog);
                } catch (\Exception) {
                    DB::table('log__'.$idProject)->insert($dataLog);
                }
            } catch (\Exception $e) {
                Log::warning('Failed to insert error log to project table: '.$e->getMessage());
            }
        }
        Log::error(self::redactSensitiveData($error));
    }

    public static function sendLog(
        string $msg,
        mixed $data = '',
        string $idProject = '',
        string $key = ''
    ): void {
        $sanitizedData = self::redactSensitiveData($data);
        $info['ip'] = LogHelper::getClientIP();
        $info['key'] = $key;
        $info['message'] = $msg;
        $info['data'] = $sanitizedData;
        if (! empty($idProject)) {
            try {
                $dateNow = date('Y-m-d H:i:s');
                $dataLog['ip'] = LogHelper::getClientIP();
                $dataLog['key'] = $key;
                $dataLog['value'] = is_string($sanitizedData) ? $sanitizedData : json_encode($sanitizedData);
                $dataLog['created_at'] = $dateNow;
                $dataLog['updated_at'] = $dateNow;
                try {
                    DB::table('z__log__'.$idProject)->insert($dataLog);
                } catch (\Exception) {
                    DB::table('log__'.$idProject)->insert($dataLog);
                }
            } catch (\Exception $e) {
                Log::warning('Failed to insert log to project table: '.$e->getMessage());
            }
        }
        Log::info($info);
    }

    public static function redactSensitiveData(mixed $data): mixed
    {
        // With debug enabled the logs are read by developers who need the real
        // values; production keeps everything redacted.
        if (config('app.debug')) {
            return $data;
        }

        if (is_array($data)) {
            $cleaned = [];
            foreach ($data as $key => $value) {
                if (is_string($key) && self::isSensitiveKey($key)) {
                    $cleaned[$key] = '***REDACTED***';
                } else {
                    $cleaned[$key] = self::redactSensitiveData($value);
                }
            }

            return $cleaned;
        }

        if (is_object($data)) {
            $array = (array) $data;

            return (object) self::redactSensitiveData($array);
        }

        if (is_string($data)) {
            $trimmed = trim($data);

            if (str_starts_with($trimmed, '{') || str_starts_with($trimmed, '[')) {
                $decoded = json_decode($data, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    return json_encode(self::redactSensitiveData($decoded));
                }
            }

            // Gateways log headers as pre-formatted "Name: value" strings, which
            // key-based redaction cannot see.
            if (preg_match('/^([A-Za-z0-9_.-]+)\s*[:=]\s*(.+)$/s', $trimmed, $matches) === 1
                && self::isSensitiveKey($matches[1])) {
                return $matches[1].': ***REDACTED***';
            }
        }

        return $data;
    }

    /**
     * Compare keys ignoring case and -/_/. separators so that on-signature,
     * on_signature and On-Signature all match the same entry.
     */
    private static function isSensitiveKey(string $key): bool
    {
        $normalized = str_replace(['-', '_', '.', ' '], '', strtolower($key));

        foreach (self::SENSITIVE_KEYS as $sensitive) {
            if (str_replace(['-', '_', '.', ' '], '', $sensitive) === $normalized) {
                return true;
            }
        }

        return false;
    }

    public static function getClientIP(): string
    {
        $request = request();
        if ($request->ip()) {
            return $request->ip();
        }

        return 'UNKNOWN';
    }
}
