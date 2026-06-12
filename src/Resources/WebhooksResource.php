<?php

declare(strict_types=1);

namespace Zayono\Resources;

use Zayono\Helpers\Webhooks;

/**
 * Instance-level wrapper around `Helpers\Webhooks` so callers can do
 *
 *     $zayono->webhooks->verify($payload, $signature, $secret);
 *
 * in addition to the static `Webhooks::verify(...)` form.
 */
final class WebhooksResource
{
    public function verify(string $payload, string $signature, string $secret): bool
    {
        return Webhooks::verify($payload, $signature, $secret);
    }

    public function sign(string $payload, string $secret): string
    {
        return Webhooks::sign($payload, $secret);
    }
}
