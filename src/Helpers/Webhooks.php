<?php

declare(strict_types=1);

namespace Zayono\Helpers;

/**
 * Helper for verifying incoming Zayono webhook signatures.
 *
 * The Zayono backend signs every outbound webhook payload with
 * HMAC-SHA256 keyed by the per-endpoint secret, and sends the
 * signature in the `X-Zayono-Signature` header formatted as:
 *
 *     sha256=<lowercase-hex-digest>
 *
 * Verification MUST use `hash_equals` to be timing-safe. The helper
 * accepts the raw signature header (with or without the `sha256=`
 * prefix) so callers don't have to strip it manually.
 *
 * Example:
 *
 *     $payload   = file_get_contents('php://input');
 *     $signature = $_SERVER['HTTP_X_ZAYONO_SIGNATURE'] ?? '';
 *     $secret    = getenv('ZAYONO_WEBHOOK_SECRET');
 *
 *     if (!Webhooks::verify($payload, $signature, $secret)) {
 *         http_response_code(401);
 *         exit('Invalid signature');
 *     }
 */
final class Webhooks
{
    private const PREFIX = 'sha256=';

    private function __construct()
    {
    }

    /**
     * Verify that `$signatureHeader` is a valid HMAC-SHA256 signature
     * of `$payload` under `$secret`.
     *
     * Returns false (never throws) on any malformed input — callers
     * can use a single `if (!verify(...))` branch to reject.
     */
    public static function verify(string $payload, string $signatureHeader, string $secret): bool
    {
        if ($secret === '' || $signatureHeader === '') {
            return false;
        }

        $provided = self::stripPrefix($signatureHeader);
        if ($provided === '' || !ctype_xdigit($provided)) {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $secret);

        // hash_equals requires equal-length strings; if the caller
        // sends a truncated digest, length mismatch already implies
        // failure but hash_equals is still the right primitive.
        if (strlen($provided) !== strlen($expected)) {
            return false;
        }

        return hash_equals($expected, strtolower($provided));
    }

    /**
     * Compute the signature value the SDK would emit for `$payload`.
     * Useful in tests and when re-signing replays.
     */
    public static function sign(string $payload, string $secret): string
    {
        return self::PREFIX . hash_hmac('sha256', $payload, $secret);
    }

    private static function stripPrefix(string $signatureHeader): string
    {
        $sig = trim($signatureHeader);
        if (str_starts_with($sig, self::PREFIX)) {
            return substr($sig, strlen(self::PREFIX));
        }
        return $sig;
    }
}
