<?php

declare(strict_types=1);

namespace Zayono\Client;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request as Psr7Request;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Zayono\Exceptions\AuthenticationException;
use Zayono\Exceptions\NetworkException;
use Zayono\Exceptions\RateLimitException;
use Zayono\Exceptions\ResourceNotFoundException;
use Zayono\Exceptions\ServerException;
use Zayono\Exceptions\ValidationException;
use Zayono\Exceptions\ZayonoException;
use Zayono\Util\IdempotencyKey;
use Zayono\Version;

/**
 * Internal HTTP client wrapping Guzzle (or any PSR-18 client).
 *
 * Responsibilities:
 *  - inject `Authorization`, `User-Agent`, `Accept`, and `Content-Type`
 *  - generate `X-Idempotency-Key` (UUIDv4) on POST/PATCH/DELETE unless
 *    one was supplied via $options['idempotency_key']
 *  - retry transient failures (5xx, 429, network) with exponential
 *    backoff: 250ms → 1s → 4s (configurable via `maxRetries`)
 *  - map HTTP status codes onto the SDK's typed exception hierarchy
 *  - unwrap the standard `{message, data, errors}` envelope and
 *    return `data` directly to resource classes
 *
 * The client is constructible with either a custom `ClientInterface`
 * (PSR-18 — any implementation works) or — by default — a Guzzle 7
 * client with a configured `HandlerStack`. Tests use this seam to
 * inject `MockHandler`.
 */
final class HttpClient
{
    public const DEFAULT_BASE_URL = 'https://backend.zayono.com/api/v1';
    public const DEFAULT_TIMEOUT  = 30;
    public const DEFAULT_RETRIES  = 3;

    /** Backoff delays in milliseconds, per attempt index (0-based). */
    private const BACKOFF_MS = [250, 1000, 4000];

    private ClientInterface $http;
    private string $apiKey;
    private string $baseUrl;
    private int $timeout;
    private int $maxRetries;
    private LoggerInterface $logger;

    /**
     * Sleep function — accepts microseconds. Swappable in tests so
     * the suite doesn't actually block during retry tests.
     *
     * @var callable(int): void
     */
    private $sleeper;

    public function __construct(
        string $apiKey,
        ?string $baseUrl = null,
        ?int $timeout = null,
        ?int $maxRetries = null,
        ?LoggerInterface $logger = null,
        ?ClientInterface $httpClient = null,
        ?callable $sleeper = null
    ) {
        if ($apiKey === '') {
            throw new \InvalidArgumentException('Zayono API key cannot be empty.');
        }

        $this->apiKey     = $apiKey;
        $this->baseUrl    = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout    = $timeout ?? self::DEFAULT_TIMEOUT;
        $this->maxRetries = max(0, $maxRetries ?? self::DEFAULT_RETRIES);
        $this->logger     = $logger ?? new NullLogger();
        $this->sleeper    = $sleeper ?? static fn (int $microseconds) => usleep($microseconds);

        $this->http = $httpClient ?? new GuzzleClient([
            'timeout'         => $this->timeout,
            'connect_timeout' => min(10, $this->timeout),
            'handler'         => HandlerStack::create(),
            'http_errors'     => false, // we map status codes ourselves
        ]);
    }

    /**
     * Perform a GET request and return the unwrapped `data` payload.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>|null
     */
    public function get(string $path, array $query = [], array $headers = []): ?array
    {
        return $this->request('GET', $path, ['query' => $query, 'headers' => $headers]);
    }

    /**
     * Perform a POST request.
     *
     * @param array<string, mixed> $body
     * @param array<string, mixed> $options Extra options:
     *    - `idempotency_key`: string|null — overrides auto-generation
     *    - `headers`: array<string,string>
     * @return array<string, mixed>|null
     */
    public function post(string $path, array $body = [], array $options = []): ?array
    {
        return $this->request('POST', $path, ['json' => $body] + $options);
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>|null
     */
    public function patch(string $path, array $body = [], array $options = []): ?array
    {
        return $this->request('PATCH', $path, ['json' => $body] + $options);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function delete(string $path, array $options = []): ?array
    {
        return $this->request('DELETE', $path, $options);
    }

    /**
     * Core request dispatcher with retry loop.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>|null
     */
    private function request(string $method, string $path, array $options): ?array
    {
        $url = $this->buildUrl($path, $options['query'] ?? []);

        $headers = $this->defaultHeaders();
        if (!empty($options['headers']) && is_array($options['headers'])) {
            foreach ($options['headers'] as $name => $value) {
                $headers[$name] = (string) $value;
            }
        }

        // Idempotency: auto-generate for state-mutating verbs unless
        // the caller passed an explicit key. The backend strictly
        // validates the format (Str::isUuid) — so we validate here
        // too rather than send an invalid key and 400.
        if ($this->isMutating($method)) {
            $explicit = $options['idempotency_key'] ?? null;
            if (is_string($explicit) && $explicit !== '') {
                if (!IdempotencyKey::isValid($explicit)) {
                    throw new \InvalidArgumentException(
                        'idempotency_key must be a canonical UUID v4 string.'
                    );
                }
                $headers['X-Idempotency-Key'] = $explicit;
            } else {
                $headers['X-Idempotency-Key'] = IdempotencyKey::generate();
            }
        }

        $body = null;
        if (array_key_exists('json', $options) && $options['json'] !== null) {
            $body = json_encode(
                $options['json'],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );
            if ($body === false) {
                throw new \InvalidArgumentException(
                    'Failed to JSON-encode request body: ' . json_last_error_msg()
                );
            }
            $headers['Content-Type'] = 'application/json';
        }

        $request = new Psr7Request($method, $url, $headers, $body);

        $this->logger->info('Zayono request', [
            'method' => $method,
            'url'    => $url,
        ]);

        $attempt        = 0;
        $lastException  = null;

        while (true) {
            try {
                $response = $this->http->sendRequest($request);
            } catch (ConnectException $e) {
                $lastException = $e;
                $response      = null;
            } catch (RequestException $e) {
                // Guzzle throws RequestException on some transport
                // errors even with http_errors=false — treat as
                // network-class for retry purposes if no response.
                if ($e->hasResponse()) {
                    $response = $e->getResponse();
                } else {
                    $lastException = $e;
                    $response      = null;
                }
            } catch (\Psr\Http\Client\NetworkExceptionInterface $e) {
                $lastException = $e;
                $response      = null;
            } catch (\Psr\Http\Client\ClientExceptionInterface $e) {
                // Other PSR-18 transport-level failure; treat as network.
                $lastException = $e;
                $response      = null;
            }

            if ($response === null) {
                // Network error path.
                $shouldRetry = $attempt < $this->maxRetries;
                if (!$shouldRetry) {
                    $this->logger->warning('Zayono network failure (retries exhausted)', [
                        'method'  => $method,
                        'url'     => $url,
                        'attempt' => $attempt,
                    ]);
                    throw new NetworkException(
                        'Network error contacting Zayono: ' .
                        ($lastException?->getMessage() ?? 'unknown'),
                        null,
                        null,
                        null,
                        $lastException
                    );
                }
                $this->logger->warning('Zayono network failure (retrying)', [
                    'method'  => $method,
                    'url'     => $url,
                    'attempt' => $attempt + 1,
                ]);
                $this->sleep($this->backoffFor($attempt));
                $attempt++;
                continue;
            }

            $status = $response->getStatusCode();

            // Retry transient HTTP failures.
            if ($this->isRetryableStatus($status) && $attempt < $this->maxRetries) {
                // Only 429 honours ``Retry-After`` — for 502/503/504 the
                // upstream is usually mid-deploy or under load, and the
                // header (when present at all) tends to be a stale hint.
                // Our own jittered exponential schedule recovers faster.
                $delayMs = $status === 429
                    ? ($this->retryAfterMs($response) ?? $this->backoffFor($attempt))
                    : $this->backoffFor($attempt);
                $this->logger->warning('Zayono transient HTTP error (retrying)', [
                    'method'  => $method,
                    'url'     => $url,
                    'status'  => $status,
                    'attempt' => $attempt + 1,
                    'delay_ms' => $delayMs,
                ]);
                $this->sleep($delayMs);
                $attempt++;
                continue;
            }

            // Terminal: success or non-retryable error — handle below.
            if ($status >= 400) {
                $this->logger->warning('Zayono API error', [
                    'method' => $method,
                    'url'    => $url,
                    'status' => $status,
                ]);
                $this->throwForResponse($response);
            }

            return $this->extractData($response);
        }
    }

    /**
     * Parse the response body and raise the appropriate typed exception.
     *
     * The backend envelope is `{message, data, errors}` for normal
     * controller responses, and Laravel's auto-422 shape
     * `{message, errors: { field: [...] }}` for ValidationException.
     * Both shapes are handled.
     */
    private function throwForResponse(ResponseInterface $response): void
    {
        $status    = $response->getStatusCode();
        $requestId = $response->getHeaderLine('X-Request-Id') ?: null;

        $bodyText = (string) $response->getBody();
        $body     = $this->decodeJsonOrNull($bodyText);

        $message = is_array($body) && isset($body['message']) && is_string($body['message'])
            ? $body['message']
            : sprintf('Zayono API returned HTTP %d', $status);

        $errors = null;
        if (is_array($body) && isset($body['errors']) && is_array($body['errors'])) {
            /** @var array<string, mixed> $errors */
            $errors = $body['errors'];
        }

        switch (true) {
            case $status === 401:
                throw new AuthenticationException($message, $status, $errors, $requestId);

            case $status === 404:
                throw new ResourceNotFoundException($message, $status, $errors, $requestId);

            case $status === 422:
                /** @var array<string, string[]> $errors */
                throw new ValidationException($message, $status, $errors ?? [], $requestId);

            case $status === 429:
                $retryAfter = $this->retryAfterSeconds($response);
                throw new RateLimitException($message, $retryAfter, $status, $errors, $requestId);

            case $status >= 500:
                throw new ServerException($message, $status, $errors, $requestId);

            default:
                throw new ZayonoException($message, $status, $errors, $requestId);
        }
    }

    /**
     * Unwrap the `{message, data, errors}` envelope and return `data`.
     *
     * Some endpoints return non-JSON 204s; in that case we return
     * null. Some return a flat object without the envelope (legacy);
     * we return the whole body in that case.
     *
     * @return array<string, mixed>|null
     */
    private function extractData(ResponseInterface $response): ?array
    {
        if ($response->getStatusCode() === 204) {
            return null;
        }

        $bodyText = (string) $response->getBody();
        if ($bodyText === '') {
            return null;
        }

        $decoded = $this->decodeJsonOrNull($bodyText);
        if (!is_array($decoded)) {
            return null;
        }

        // Standard envelope: pull `data` out.
        if (array_key_exists('data', $decoded) && array_key_exists('message', $decoded)) {
            $data = $decoded['data'];
            return is_array($data) ? $data : ['value' => $data];
        }

        return $decoded;
    }

    /**
     * @return array<mixed>|null
     */
    private function decodeJsonOrNull(string $text): ?array
    {
        try {
            $decoded = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array<string, string>
     */
    private function defaultHeaders(): array
    {
        return [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'User-Agent'    => Version::userAgent(),
            'Accept'        => 'application/json',
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $url = $this->baseUrl . '/' . ltrim($path, '/');
        if ($query !== []) {
            // Filter out nulls — `http_build_query` would encode them as empty strings.
            $filtered = array_filter($query, static fn ($v) => $v !== null);
            if ($filtered !== []) {
                $url .= (str_contains($url, '?') ? '&' : '?')
                    . http_build_query($filtered, '', '&', PHP_QUERY_RFC3986);
            }
        }
        return $url;
    }

    private function isMutating(string $method): bool
    {
        return in_array(strtoupper($method), ['POST', 'PATCH', 'PUT', 'DELETE'], true);
    }

    private function isRetryableStatus(int $status): bool
    {
        return $status === 429 || $status === 502 || $status === 503 || $status === 504;
    }

    /**
     * Backoff in microseconds for attempt index $attempt (0-based).
     * Defaults to 4 s past the configured table length, with ±20% jitter
     * to spread retries from many concurrent clients — matches the
     * Node + Python SDKs.
     */
    private function backoffFor(int $attempt): int
    {
        $ms = self::BACKOFF_MS[$attempt] ?? 4000;
        $minMs = (int) floor($ms * 0.8);
        $maxMs = (int) ceil($ms * 1.2);
        // ``random_int`` is cryptographically sound; here we just want a
        // uniform pick across the jitter window. Bounds are inclusive.
        $jittered = random_int($minMs, $maxMs);
        return $jittered * 1000;
    }

    /**
     * Read `Retry-After` from a 429 response, in microseconds.
     */
    private function retryAfterMs(ResponseInterface $response): ?int
    {
        $seconds = $this->retryAfterSeconds($response);
        if ($seconds === null) {
            return null;
        }
        // Cap at 60s to bound test/CI runtime if a buggy server
        // returns absurd values.
        $seconds = min($seconds, 60);
        return $seconds * 1_000_000;
    }

    private function retryAfterSeconds(ResponseInterface $response): ?int
    {
        $value = $response->getHeaderLine('Retry-After');
        if ($value === '') {
            return null;
        }
        if (ctype_digit($value)) {
            return (int) $value;
        }
        // HTTP-date form — RFC 7231. Compute seconds from now.
        $ts = strtotime($value);
        if ($ts === false) {
            return null;
        }
        $delta = $ts - time();
        return $delta > 0 ? $delta : 0;
    }

    private function sleep(int $microseconds): void
    {
        if ($microseconds > 0) {
            ($this->sleeper)($microseconds);
        }
    }

    public function getApiKey(): string
    {
        return $this->apiKey;
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }
}
