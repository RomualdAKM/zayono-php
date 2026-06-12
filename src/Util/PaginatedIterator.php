<?php

declare(strict_types=1);

namespace Zayono\Util;

use Generator;
use IteratorAggregate;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Lazy iterator over every page of a paginated Zayono endpoint.
 *
 * `foreach ($zayono->payments->list([...]) as $payment) { ... }`
 *
 * Pages are fetched on-demand: the SDK starts with page 1, yields
 * each item, then advances to `current_page + 1` until reaching
 * `last_page` (or until the server returns an empty page, whichever
 * comes first — defensive against off-by-one in custom pagers).
 *
 * The Zayono `data` payload comes in two shapes depending on the
 * endpoint:
 *
 *   1. `{ items: [...], pagination: {current_page, last_page, ...} }`
 *      where `items` is a per-resource key (`customers`, `payments`…)
 *   2. `{ data: [...], meta: {...} }` (Laravel paginate() default)
 *
 * The fetcher callable is responsible for shape normalisation; it
 * MUST return `['items' => array, 'last_page' => int|null]`.
 *
 * @implements IteratorAggregate<int, array<string, mixed>>
 */
final class PaginatedIterator implements IteratorAggregate
{
    /**
     * Hard ceiling on auto-pagination. Without a ``last_page`` from
     * the server an iterator could loop forever if a fetcher always
     * returned non-empty pages — this caps the SDK at 1000 pages
     * (≈ 20 000 rows at the default ``perPage=20``). Mirrors the
     * Python SDK's ``DEFAULT_MAX_PAGES``.
     */
    public const DEFAULT_MAX_PAGES = 1000;

    /** @var callable(int, int): array{items: array<int, array<string, mixed>>, last_page: int|null} */
    private $fetcher;

    /** @var array<string, mixed> */
    private array $query;

    private int $perPage;
    private int $maxPages;
    private LoggerInterface $logger;

    /**
     * @param callable(int, int): array{items: array<int, array<string, mixed>>, last_page: int|null} $fetcher
     * @param array<string, mixed> $query
     */
    public function __construct(
        callable $fetcher,
        array $query = [],
        int $perPage = 20,
        ?int $maxPages = null,
        ?LoggerInterface $logger = null
    ) {
        $this->fetcher  = $fetcher;
        $this->query    = $query;
        $this->perPage  = max(1, $perPage);
        $this->maxPages = $maxPages !== null ? max(1, $maxPages) : self::DEFAULT_MAX_PAGES;
        $this->logger   = $logger ?? new NullLogger();
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function getIterator(): Generator
    {
        $page          = 1;
        $emittedIndex  = 0;
        // Start at the SDK's hard cap; if the server later reports a
        // smaller ``last_page`` we shrink to that.
        $maxPages      = $this->maxPages;

        do {
            $result = ($this->fetcher)($page, $this->perPage);
            $items  = $result['items'];

            if ($items === []) {
                return;
            }

            foreach ($items as $item) {
                yield $emittedIndex++ => $item;
            }

            if (isset($result['last_page']) && $result['last_page'] !== null) {
                $maxPages = min($maxPages, (int) $result['last_page']);
            }

            if ($page >= $maxPages) {
                if ($maxPages === $this->maxPages
                    && (!isset($result['last_page']) || $result['last_page'] === null)) {
                    // Reached the SDK ceiling without a server-supplied
                    // ``last_page`` — log so operators can spot fetchers
                    // that never terminate.
                    $this->logger->warning(
                        'Zayono PaginatedIterator reached hard cap without server-supplied last_page',
                        ['max_pages' => $this->maxPages]
                    );
                }
                return;
            }

            $page++;
        } while (true);
    }

    /**
     * Materialise every page into a flat array. Use with care on
     * large result sets — prefer `foreach` to keep memory bounded.
     *
     * @return array<int, array<string, mixed>>
     */
    public function toArray(): array
    {
        return iterator_to_array($this, false);
    }
}
