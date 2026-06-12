<?php

declare(strict_types=1);

namespace Zayono\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zayono\Helpers\Webhooks;

final class WebhooksTest extends TestCase
{
    private const SECRET  = 'whsec_test_RtVoekN0bGdjekZW';
    private const PAYLOAD = '{"event":"payment.succeeded","data":{"id":"pay_123","amount":5000,"currency":"XOF"}}';

    public function test_verify_accepts_valid_signature_with_prefix(): void
    {
        $signature = 'sha256=' . hash_hmac('sha256', self::PAYLOAD, self::SECRET);

        self::assertTrue(Webhooks::verify(self::PAYLOAD, $signature, self::SECRET));
    }

    public function test_verify_accepts_valid_signature_without_prefix(): void
    {
        $signature = hash_hmac('sha256', self::PAYLOAD, self::SECRET);

        self::assertTrue(Webhooks::verify(self::PAYLOAD, $signature, self::SECRET));
    }

    public function test_verify_rejects_tampered_payload(): void
    {
        $signature = 'sha256=' . hash_hmac('sha256', self::PAYLOAD, self::SECRET);
        $tampered  = str_replace('5000', '9999', self::PAYLOAD);

        self::assertFalse(Webhooks::verify($tampered, $signature, self::SECRET));
    }

    public function test_verify_rejects_wrong_secret(): void
    {
        $signature = 'sha256=' . hash_hmac('sha256', self::PAYLOAD, self::SECRET);

        self::assertFalse(Webhooks::verify(self::PAYLOAD, $signature, 'whsec_other_secret'));
    }

    public function test_verify_rejects_empty_signature(): void
    {
        self::assertFalse(Webhooks::verify(self::PAYLOAD, '', self::SECRET));
    }

    public function test_verify_rejects_empty_secret(): void
    {
        $signature = 'sha256=' . hash_hmac('sha256', self::PAYLOAD, self::SECRET);

        self::assertFalse(Webhooks::verify(self::PAYLOAD, $signature, ''));
    }

    public function test_verify_rejects_non_hex_signature(): void
    {
        self::assertFalse(Webhooks::verify(self::PAYLOAD, 'sha256=not-hex-content!!', self::SECRET));
    }

    public function test_verify_rejects_truncated_signature(): void
    {
        $sig = 'sha256=' . substr(hash_hmac('sha256', self::PAYLOAD, self::SECRET), 0, 30);

        self::assertFalse(Webhooks::verify(self::PAYLOAD, $sig, self::SECRET));
    }

    public function test_sign_round_trips_with_verify(): void
    {
        $sig = Webhooks::sign(self::PAYLOAD, self::SECRET);

        self::assertStringStartsWith('sha256=', $sig);
        self::assertTrue(Webhooks::verify(self::PAYLOAD, $sig, self::SECRET));
    }

    public function test_verify_uses_timing_safe_comparison(): void
    {
        // We can't directly observe hash_equals timing, but we can
        // exercise the path with a signature of the right length
        // but wrong content — the function must return false rather
        // than throw or short-circuit on the first mismatched char.
        $expected = hash_hmac('sha256', self::PAYLOAD, self::SECRET);
        // Flip the very first character — same length, different value.
        $forged   = ($expected[0] === '0' ? '1' : '0') . substr($expected, 1);

        self::assertFalse(Webhooks::verify(self::PAYLOAD, $forged, self::SECRET));
    }
}
