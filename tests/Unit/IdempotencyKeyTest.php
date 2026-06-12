<?php

declare(strict_types=1);

namespace Zayono\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zayono\Util\IdempotencyKey;

final class IdempotencyKeyTest extends TestCase
{
    public function test_generates_canonical_uuid_v4(): void
    {
        $uuid = IdempotencyKey::generate();

        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $uuid,
            'Generated UUID must match RFC 4122 v4 canonical form'
        );
    }

    public function test_generates_distinct_values_across_calls(): void
    {
        $first  = IdempotencyKey::generate();
        $second = IdempotencyKey::generate();

        self::assertNotSame($first, $second);
    }

    public function test_is_valid_accepts_canonical_uuids(): void
    {
        self::assertTrue(IdempotencyKey::isValid(IdempotencyKey::generate()));
        self::assertTrue(IdempotencyKey::isValid('019e5eaf-cb99-4351-a6d5-c219e28534db'));
    }

    public function test_is_valid_rejects_non_v4_variants(): void
    {
        // v1 UUID (timestamp-based) — version nibble is "1" not "4".
        self::assertFalse(IdempotencyKey::isValid('a8098c1a-f86e-11da-bd1a-00112444be1e'));
        // Missing dashes.
        self::assertFalse(IdempotencyKey::isValid(str_replace('-', '', IdempotencyKey::generate())));
        // Empty.
        self::assertFalse(IdempotencyKey::isValid(''));
        // Garbage.
        self::assertFalse(IdempotencyKey::isValid('not-a-uuid'));
    }
}
