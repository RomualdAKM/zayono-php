<?php

declare(strict_types=1);

namespace Zayono\Tests\Unit;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Zayono\Client\HttpClient;
use Zayono\Exceptions\AuthenticationException;
use Zayono\Exceptions\NetworkException;
use Zayono\Exceptions\RateLimitException;
use Zayono\Exceptions\ResourceNotFoundException;
use Zayono\Exceptions\ServerException;
use Zayono\Exceptions\ValidationException;
use Zayono\Util\IdempotencyKey;

final class HttpClientTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $history = [];

    /**
     * Build an HttpClient whose Guzzle handler is preloaded with
     * `$responses` (or queued exceptions). Every dispatched request
     * is appended to `$this->history` so tests can assert headers.
     *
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
            sleeper:    $sleeper ?? static fn (int $us) => null, // no real sleep in tests
        );
    }

    private function lastRequest(): RequestInterface
    {
        $entry = end($this->history);
        self::assertIsArray($entry, 'no requests captured');
        self::assertInstanceOf(RequestInterface::class, $entry['request']);
        return $entry['request'];
    }

    private function envelope(mixed $data, string $message = 'ok'): string
    {
        return (string) json_encode([
            'message' => $message,
            'data'    => $data,
            'errors'  => null,
        ]);
    }

    public function test_authorization_header_is_sent(): void
    {
        $client = $this->makeClient([
            new Response(200, ['Content-Type' => 'application/json'], $this->envelope(['ok' => true])),
        ]);

        $client->get('payments/abc');

        self::assertSame(
            'Bearer zyn_test_dummykey',
            $this->lastRequest()->getHeaderLine('Authorization')
        );
    }

    public function test_user_agent_header_is_sent(): void
    {
        $client = $this->makeClient([
            new Response(200, [], $this->envelope([])),
        ]);

        $client->get('customers');

        $ua = $this->lastRequest()->getHeaderLine('User-Agent');
        self::assertStringStartsWith('Zayono-PHP/', $ua);
        self::assertStringContainsString('(php/' . PHP_VERSION . ')', $ua);
    }

    public function test_idempotency_key_auto_generated_on_post(): void
    {
        $client = $this->makeClient([
            new Response(201, [], $this->envelope(['id' => 'pay_1'])),
        ]);

        $client->post('payments/initialize', ['amount' => 1000]);

        $key = $this->lastRequest()->getHeaderLine('X-Idempotency-Key');
        self::assertNotSame('', $key);
        self::assertTrue(IdempotencyKey::isValid($key));
    }

    public function test_idempotency_key_not_sent_on_get(): void
    {
        $client = $this->makeClient([
            new Response(200, [], $this->envelope(['id' => 'pay_1'])),
        ]);

        $client->get('payments/pay_1');

        self::assertSame('', $this->lastRequest()->getHeaderLine('X-Idempotency-Key'));
    }

    public function test_explicit_idempotency_key_is_respected(): void
    {
        $client = $this->makeClient([
            new Response(201, [], $this->envelope(['id' => 'pay_1'])),
        ]);

        $explicit = IdempotencyKey::generate();
        $client->post('payments/initialize', ['amount' => 1000], ['idempotency_key' => $explicit]);

        self::assertSame($explicit, $this->lastRequest()->getHeaderLine('X-Idempotency-Key'));
    }

    public function test_invalid_explicit_idempotency_key_rejected_client_side(): void
    {
        $client = $this->makeClient([
            new Response(201, [], $this->envelope(['id' => 'pay_1'])),
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $client->post('payments/initialize', ['amount' => 1000], ['idempotency_key' => 'not-a-uuid']);
    }

    public function test_envelope_data_is_unwrapped(): void
    {
        $client = $this->makeClient([
            new Response(200, [], $this->envelope(['id' => 'pay_1', 'status' => 'success'])),
        ]);

        $result = $client->get('payments/pay_1');

        self::assertSame(['id' => 'pay_1', 'status' => 'success'], $result);
    }

    public function test_query_string_is_built_correctly(): void
    {
        $client = $this->makeClient([
            new Response(200, [], $this->envelope([])),
        ]);

        $client->get('payments', ['status' => 'success', 'per_page' => 50, 'ignored' => null]);

        $uri = (string) $this->lastRequest()->getUri();
        self::assertStringContainsString('status=success', $uri);
        self::assertStringContainsString('per_page=50', $uri);
        self::assertStringNotContainsString('ignored', $uri, 'null filters must be dropped');
    }

    public function test_401_maps_to_authentication_exception(): void
    {
        $client = $this->makeClient([
            new Response(401, [], (string) json_encode([
                'message' => 'Invalid API key.',
                'data'    => null,
                'errors'  => null,
            ])),
        ]);

        try {
            $client->get('payments/abc');
            self::fail('expected AuthenticationException');
        } catch (AuthenticationException $e) {
            self::assertSame(401, $e->getStatusCode());
            self::assertSame('Invalid API key.', $e->getMessage());
        }
    }

    public function test_404_maps_to_resource_not_found(): void
    {
        $client = $this->makeClient([
            new Response(404, [], (string) json_encode([
                'message' => 'Payment not found.',
                'data'    => null,
                'errors'  => null,
            ])),
        ]);

        $this->expectException(ResourceNotFoundException::class);
        $client->get('payments/missing');
    }

    public function test_422_maps_to_validation_exception_with_errors(): void
    {
        $client = $this->makeClient([
            new Response(422, [], (string) json_encode([
                'message' => 'The given data was invalid.',
                'errors'  => [
                    'amount'   => ['The amount field is required.'],
                    'currency' => ['The selected currency is invalid.'],
                ],
            ])),
        ]);

        try {
            $client->post('payments/initialize', []);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertArrayHasKey('amount', $e->errors);
            self::assertSame(['The amount field is required.'], $e->errors['amount']);
        }
    }

    public function test_429_maps_to_rate_limit_with_retry_after(): void
    {
        // 4x 429 — beyond maxRetries=3 — so we surface the exception.
        $client = $this->makeClient([
            new Response(429, ['Retry-After' => '7'], (string) json_encode([
                'message' => 'Too many requests',
                'errors'  => null,
            ])),
            new Response(429, ['Retry-After' => '7'], (string) json_encode([
                'message' => 'Too many requests',
                'errors'  => null,
            ])),
            new Response(429, ['Retry-After' => '7'], (string) json_encode([
                'message' => 'Too many requests',
                'errors'  => null,
            ])),
            new Response(429, ['Retry-After' => '7'], (string) json_encode([
                'message' => 'Too many requests',
                'errors'  => null,
            ])),
        ]);

        try {
            $client->get('payments');
            self::fail('expected RateLimitException');
        } catch (RateLimitException $e) {
            self::assertSame(429, $e->getStatusCode());
            self::assertSame(7, $e->retryAfter);
        }
    }

    public function test_503_retried_then_succeeds(): void
    {
        $client = $this->makeClient([
            new Response(503, [], '{"message":"Maintenance","errors":null}'),
            new Response(503, [], '{"message":"Maintenance","errors":null}'),
            new Response(200, [], $this->envelope(['id' => 'pay_1'])),
        ]);

        $result = $client->get('payments/pay_1');

        self::assertSame(['id' => 'pay_1'], $result);
        self::assertCount(3, $this->history, 'expected 3 dispatched requests');
    }

    public function test_500_not_retried_only_502_503_504_are(): void
    {
        // The spec says: retry 502/503/504, NOT 500.
        $client = $this->makeClient([
            new Response(500, [], '{"message":"Internal","errors":null}'),
        ]);

        try {
            $client->get('payments');
            self::fail('expected ServerException');
        } catch (ServerException $e) {
            self::assertSame(500, $e->getStatusCode());
        }
        self::assertCount(1, $this->history, '500 must not be retried');
    }

    public function test_4xx_not_retried(): void
    {
        $client = $this->makeClient([
            new Response(400, [], '{"message":"Bad request","errors":null}'),
        ]);

        try {
            $client->get('payments');
            self::fail('expected ZayonoException');
        } catch (\Zayono\Exceptions\ZayonoException $e) {
            self::assertSame(400, $e->getStatusCode());
        }
        self::assertCount(1, $this->history, '4xx must not be retried');
    }

    public function test_502_exhausts_retries_then_throws_server_exception(): void
    {
        $client = $this->makeClient([
            new Response(502, [], '{"message":"Bad gateway","errors":null}'),
            new Response(502, [], '{"message":"Bad gateway","errors":null}'),
            new Response(502, [], '{"message":"Bad gateway","errors":null}'),
            new Response(502, [], '{"message":"Bad gateway","errors":null}'),
        ]);

        try {
            $client->get('payments');
            self::fail('expected ServerException');
        } catch (ServerException $e) {
            self::assertSame(502, $e->getStatusCode());
        }
        self::assertCount(4, $this->history, '1 initial + 3 retries = 4 calls');
    }

    public function test_connection_error_is_retried(): void
    {
        $client = $this->makeClient([
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://backend.zayono.com/api/v1/payments')
            ),
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://backend.zayono.com/api/v1/payments')
            ),
            new Response(200, [], $this->envelope(['ok' => true])),
        ]);

        $result = $client->get('payments');

        self::assertSame(['ok' => true], $result);
        self::assertCount(3, $this->history);
    }

    public function test_connection_error_exhausted_throws_network_exception(): void
    {
        $client = $this->makeClient([
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://backend.zayono.com/api/v1/payments')
            ),
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://backend.zayono.com/api/v1/payments')
            ),
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://backend.zayono.com/api/v1/payments')
            ),
            new \GuzzleHttp\Exception\ConnectException(
                'Connection refused',
                new \GuzzleHttp\Psr7\Request('GET', 'https://backend.zayono.com/api/v1/payments')
            ),
        ]);

        $this->expectException(NetworkException::class);
        $client->get('payments');
    }

    public function test_request_id_is_propagated_on_errors(): void
    {
        $client = $this->makeClient([
            new Response(404, ['X-Request-Id' => 'req_abc123'], (string) json_encode([
                'message' => 'Not found',
                'data'    => null,
                'errors'  => null,
            ])),
        ]);

        try {
            $client->get('payments/missing');
            self::fail('expected ResourceNotFoundException');
        } catch (ResourceNotFoundException $e) {
            self::assertSame('req_abc123', $e->getRequestId());
        }
    }

    public function test_post_body_is_json_encoded(): void
    {
        $client = $this->makeClient([
            new Response(201, [], $this->envelope(['id' => 'pay_1'])),
        ]);

        $client->post('payments/initialize', [
            'amount'         => 5000,
            'currency'       => 'XOF',
            'customer_email' => 'jean@example.com',
        ]);

        $req     = $this->lastRequest();
        self::assertSame('application/json', $req->getHeaderLine('Content-Type'));
        $decoded = json_decode((string) $req->getBody(), true);
        self::assertSame([
            'amount'         => 5000,
            'currency'       => 'XOF',
            'customer_email' => 'jean@example.com',
        ], $decoded);
    }

    public function test_empty_api_key_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new HttpClient(apiKey: '');
    }

    public function test_retry_uses_retry_after_header_when_present(): void
    {
        // Capture every sleep duration to assert the 429 path used
        // Retry-After rather than the default backoff table.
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

        $result = $client->get('payments');

        self::assertSame(['ok' => true], $result);
        self::assertCount(1, $sleeps, 'expected exactly one sleep between attempts');
        self::assertSame(2_000_000, $sleeps[0], 'sleep must match Retry-After (2s = 2_000_000us)');
    }
}
