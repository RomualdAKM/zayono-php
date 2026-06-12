<?php

declare(strict_types=1);

namespace Zayono\Util;

/**
 * RFC 4122 v4 (random) UUID generator with no external dependency.
 *
 * The Zayono backend strictly validates `X-Idempotency-Key` as a
 * canonical UUID (`Str::isUuid`), so the format must match exactly:
 *
 *   xxxxxxxx-xxxx-4xxx-[8-b]xxx-xxxxxxxxxxxx
 *
 * Uses `random_bytes()`, which raises if the system CSPRNG fails —
 * we never silently fall back to a weak source.
 */
final class IdempotencyKey
{
    private function __construct()
    {
    }

    /**
     * Generate a fresh UUIDv4 string.
     *
     * @throws \Exception if no cryptographically secure source is available
     */
    public static function generate(): string
    {
        $bytes = random_bytes(16);

        // Set version (4) — high nibble of byte 6.
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        // Set variant (RFC 4122) — high two bits of byte 8 = 10.
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }

    /**
     * Validate that `$candidate` is a canonical UUID v4 string.
     */
    public static function isValid(string $candidate): bool
    {
        return (bool) preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $candidate
        );
    }
}
