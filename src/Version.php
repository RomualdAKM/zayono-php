<?php

declare(strict_types=1);

namespace Zayono;

/**
 * Version constants for the Zayono PHP SDK.
 *
 * Kept in a dedicated class so the User-Agent header and any
 * downstream telemetry can reference a single source of truth.
 */
final class Version
{
    public const VERSION = '1.0.0';

    public const USER_AGENT_PREFIX = 'Zayono-PHP';

    private function __construct()
    {
        // Static-only.
    }

    /**
     * Build the User-Agent string sent on every API request.
     */
    public static function userAgent(): string
    {
        return sprintf(
            '%s/%s (php/%s)',
            self::USER_AGENT_PREFIX,
            self::VERSION,
            PHP_VERSION
        );
    }
}
