<?php

namespace App\Support;

/**
 * HMAC-SHA256 request signing, in the common "X-Signature: sha256=<hex>" format.
 */
class Signature
{
    public static function sign(string $rawBody, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $rawBody, $secret);
    }

    public static function isValid(string $rawBody, string $secret, ?string $header): bool
    {
        if ($header === null || $header === '') {
            return false;
        }

        // Constant-time comparison so the check can't be timed.
        return hash_equals(self::sign($rawBody, $secret), trim($header));
    }
}
