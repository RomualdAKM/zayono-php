<?php

declare(strict_types=1);

namespace Zayono\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Zayono\Client\HttpClient;
use Zayono\Util\PaginatedIterator;

/**
 * R1+R2 audit fixes — B5 (backoff jitter), B6 (Retry-After 429-only), B7 (paginator cap).
 */
final class AuditFixesTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $history = [];

    /**
     * @param array<int, Response|\Throwable> $responses
     */
    private function makeClient(
        array $responses,
        ?int $maxRetries = 3,
        ?callable $sleeper = null
    ): HttpClient {
        $this->history = [];
        $mock          = new MockHandler($responses);
        $stack         = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));

        $guzzle = new GuzzleClient([
            'handler'     => $stack,
            'http_errors' => false,
        ]);

        return new HttpClient(
            apiKey:     'zyn_test_dummykey',
            baseUrl:    'https://backend.zayono.com/api/v1',
            timeout:    5,
            maxRetries: $maxRetries,
            logger:     null,
            httpClient: $guzzle,
            sleeper:    $sleeper ?? static fn (int $us) => null,
        );
    }

    private function envelope(mixed $data): string
    {
        return (string) json_encode([
            'message' => 'ok',
            'data'    => $data,
            'errors'  => null,
        ]);
    }

    // ─── B5: backoff jitter ───────────────────────────────────────────

    public function test_backoff_includes_plus_minus_twenty_percent_jitter(): void
    {
        // First retry attempt uses the 250ms base — jitter window is
        // 200..300ms ⇒ 200 000..300 000 us. Run multiple times to assert
        // the value is BOTH inside the window AND not exactly the base
        // every time (that would mean we're missing the jitter).
        $observed = [];

        for ($i = 0; $i < 20; $i++) {
            $sleeps = [];
            $client = $this->makeClient(
                [
                    new Response(503, [], '{"message":"down","errors":null}'),
                    new Response(200, [], $this->envelope(['ok' => true])),
                ],
                maxRetries: 3,
                sleeper: function (int $us) use (&$sleeps): void {
                    $sleeps[] = $us;
                }
            );

            $client->get('payments');

            self::assertCount(1, $sleeps);
            $us = $sleeps[0];
            self::assertGreaterThanOrEqual(200_000, $us, 'jitter must not dip below 80% of base');
            self::assertLessThanOrEqual(300_000, $us, 'jitter must not exceed 120% of base');
            $observed[] = $us;
        }

        // With ±20% jitter across 20 trials, at least 2 distinct values
        // is overwhelmingly likely (P[all equal] < 1e-20).
        self::assertGreaterThan(1, count(array_unique($observed)),
            'backoffFor() should produce varied values across calls');
    }

    // ─── B6: Retry-After only honoured on 429 ─────────────────────────

    public function test_503_uses_backoff_not_retry_after(): void
    {
        // A 503 with ``Retry-After: 30`` must NOT block the client for
        // 30 seconds — the spec says only 429 honours that header.
        $sleeps = [];

        $client = $this->makeClient(
            [
                new Response(503, ['Retry-After' => '30'], '{"message":"down","errors":null}'),
                new Response(200, [], $this->envelope(['ok' => true])),
            ],
            maxRetries: 3,
            sleeper: function (int $us) use (&$sleeps): void {
                $sleeps[] = $us;
            }
        );

        $client->get('payments');

        self::assertCount(1, $sleeps);
        // 30s would be 30_000_000us — we must be well below that, inside
        // the jittered 250ms window (200_000..300_000us).
        self::assertLessThan(1_000_000, $sleeps[0], '503 must not block on the 30s Retry-After hint');
        self::assertGreaterThanOrEqual(200_000, $sleeps[0]);
        self::assertLessThanOrEqual(300_000, $sleeps[0]);
    }

    public function test_429_still_honours_retry_after(): void
    {
        // Regression guard for B6: 429 must continue to honour the
        // server-supplied Retry-After (B6 only stripped it from 5xx).
        $sleeps = [];

        $client = $this->makeClient(
            [
                new Response(429, ['Retry-After' => '2'], '{"message":"slow down","errors":null}'),
                new Response(200, [], $this->envelope(['ok' => true])),
            ],
            maxRetries: 3,
            sleeper: function (int $us) use (&$sleeps): void {
                $sleeps[] = $us;
            }
        );

        $client->get('payments');

        self::assertCount(1, $sleeps);
        self::assertSame(2_000_000, $sleeps[0]);
    }

    // ─── B7: paginator hard cap ──────────────────────────────────────

    public function test_paginator_stops_at_default_hard_cap(): void
    {
        // Fetcher that never reports ``last_page`` and always returns a
        // non-empty page — without the cap this would loop forever.
        $calls = 0;
        $fetcher = function (int $page, int $perPage) use (&$calls): array {
            $calls++;
            return [
                'items' => [['id' => 'p_' . $page]],
                'last_page' => null,
            ];
        };

        $iter = new PaginatedIterator($fetcher, [], 1);
        $items = $iter->toArray();

        self::assertSame(PaginatedIterator::DEFAULT_MAX_PAGES, $calls);
        self::assertSame(PaginatedIterator::DEFAULT_MAX_PAGES, count($items));
    }

    public function test_paginator_explicit_max_pages_still_honoured(): void
    {
        $calls = 0;
        $fetcher = function (int $page, int $perPage) use (&$calls): array {
            $calls++;
            return [
                'items' => [['id' => 'p_' . $page]],
                'last_page' => null,
            ];
        };

        $iter = new PaginatedIterator($fetcher, [], 1, 5);
        $items = $iter->toArray();

        self::assertSame(5, $calls);
        self::assertCount(5, $items);
    }
}
