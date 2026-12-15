<?php

namespace App\Support;

class GuardianIdentity
{
    public static function normalizeCnic(?string $cnic): ?string
    {
        $normalized = preg_replace('/\D+/', '', $cnic ?? '') ?? '';

        return $normalized === '' ? null : $normalized;
    }

    public static function lookupHash(?string $cnic): ?string
    {
        $normalized = self::normalizeCnic($cnic);

        if (! $normalized) {
            return null;
        }

        $key = (string) config('eduminio.guardian_identity_hash_key', config('app.key'));

        return hash_hmac('sha256', $normalized, $key);
    }
}
