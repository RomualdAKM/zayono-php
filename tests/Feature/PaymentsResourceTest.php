<?php

declare(strict_types=1);

namespace Zayono\Tests\Feature;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Zayono\Zayono;

final class PaymentsResourceTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $history = [];

    private function makeZayono(array $responses): Zayono
    {
        $this->history = [];
        $mock          = new MockHandler($responses);
        $stack         = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->history));

        $guzzle = new GuzzleClient([
            'handler'     => $stack,
            'http_errors' => false,
        ]);

        return new Zayono(
            apiKey:     'zyn_test_dummy',
            baseUrl:    'https://backend.zayono.com/api/v1',
            timeout:    5,
            maxRetries: 1,
            logger:     null,
            httpClient: $guzzle,
        );
    }

    private function lastRequest(): RequestInterface
    {
        $entry = end($this->history);
        self::assertIsArray($entry);
        return $entry['request'];
    }

    public function test_create_payment_hits_initialize_endpoint(): void
    {
        $zayono = $this->makeZayono([
            new Response(201, [], (string) json_encode([
                'message' => 'Payment initialized.',
                'data'    => [
                    'id'           => '019e5eaf-cb99-7351-a6d5-c219e28534db',
                    'status'       => 'pending',
                    'amount'       => 5000,
                    'currency'     => 'XOF',
                    'checkout_url' => 'https://app.zayono.com/checkout/abc',
                ],
                'errors'  => null,
            ])),
        ]);

        $payment = $zayono->payments->create([
            'amount'         => 5000,
            'currency'       => 'XOF',
            'description'    => 'T-shirt premium',
            'customer_email' => 'jean@example.com',
        ]);

        $req = $this->lastRequest();
        self::assertSame('POST', $req->getMethod());
        self::assertStringEndsWith('/v1/payments/initialize', (string) $req->getUri());
        self::assertSame('019e5eaf-cb99-7351-a6d5-c219e28534db', $payment['id']);
        self::assertSame('https://app.zayono.com/checkout/abc', $payment['checkout_url']);
    }

    public function test_retrieve_payment(): void
    {
        $zayono = $this->makeZayono([
            new Response(200, [], (string) json_encode([
                'message' => 'Payment retrieved.',
                'data'    => ['id' => 'pay_1', 'status' => 'success'],
                'errors'  => null,
            ])),
        ]);

        $payment = $zayono->payments->retrieve('pay_1');

        self::assertSame('success', $payment['status']);
        self::assertStringEndsWith('/v1/payments/pay_1', (string) $this->lastRequest()->getUri());
    }

    public function test_verify_payment(): void
    {
        $zayono = $this->makeZayono([
            new Response(200, [], (string) json_encode([
                'message' => 'Payment verified.',
                'data'    => ['id' => 'pay_1', 'status' => 'success'],
                'errors'  => null,
            ])),
        ]);

        $payment = $zayono->payments->verify('pay_1');

        self::assertSame('success', $payment['status']);
        self::assertStringEndsWith('/v1/payments/pay_1/verify', (string) $this->lastRequest()->getUri());
    }

    public function test_list_iterates_across_pages_lazily(): void
    {
        // Page 1 — 2 items, last_page=2
        // Page 2 — 1 item
        $zayono = $this->makeZayono([
            new Response(200, [], (string) json_encode([
                'message' => 'ok',
                'data'    => [
                    'payments'   => [
                        ['id' => 'pay_1'],
                        ['id' => 'pay_2'],
                    ],
                    'pagination' => ['current_page' => 1, 'per_page' => 2, 'total' => 3, 'last_page' => 2],
                ],
                'errors'  => null,
            ])),
            new Response(200, [], (string) json_encode([
                'message' => 'ok',
                'data'    => [
                    'payments'   => [['id' => 'pay_3']],
                    'pagination' => ['current_page' => 2, 'per_page' => 2, 'total' => 3, 'last_page' => 2],
                ],
                'errors'  => null,
            ])),
        ]);

        $collected = [];
        foreach ($zayono->payments->list(['status' => 'success']) as $payment) {
            $collected[] = $payment['id'];
        }

        self::assertSame(['pay_1', 'pay_2', 'pay_3'], $collected);
        self::assertCount(2, $this->history);
    }

    public function test_create_payment_with_explicit_idempotency_key(): void
    {
        $zayono = $this->makeZayono([
            new Response(201, [], (string) json_encode([
                'message' => 'Payment initialized.',
                'data'    => ['id' => 'pay_1'],
                'errors'  => null,
            ])),
        ]);

        $key = '019e5eaf-cb99-4351-a6d5-c219e28534db';
        $zayono->payments->create([
            'amount'           => 5000,
            'currency'         => 'XOF',
            'idempotency_key'  => $key,
        ]);

        self::assertSame($key, $this->lastRequest()->getHeaderLine('X-Idempotency-Key'));
        // And the idempotency_key field must NOT leak into the body.
        $body = json_decode((string) $this->lastRequest()->getBody(), true);
        self::assertArrayNotHasKey('idempotency_key', $body);
    }

    public function test_create_payment_surface_validation_error(): void
    {
        $zayono = $this->makeZayono([
            new Response(422, [], (string) json_encode([
                'message' => 'The given data was invalid.',
                'errors'  => ['amount' => ['The amount field is required.']],
            ])),
        ]);

        $this->expectException(\Zayono\Exceptions\ValidationException::class);
        $zayono->payments->create(['currency' => 'XOF']);
    }
}
