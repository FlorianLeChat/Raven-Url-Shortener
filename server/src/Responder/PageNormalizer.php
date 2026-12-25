<?php

declare(strict_types=1);

namespace App\Responder;

use Closure;
use App\Domain\Shared\Page;

/**
 * Builds the body shared by every list read by page: its items, then where the page stands in the list.
 *
 * @author Claude
 */
final class PageNormalizer
{
    /**
     * Describes the page, each item written by the closure.
     *
     * @template T of object
     * @param Page<T> $page
     * @param Closure(T): array<string, mixed> $normalize
     * @return array{items: list<array<string, mixed>>, total: int, page: int, pageSize: int}
     *
     * @author Claude
     */
    public static function normalize(Page $page, Closure $normalize): array
    {
        return [
            'items' => array_map($normalize, array_values($page->items)),
            'total' => $page->total,
            'page' => $page->number,
            'pageSize' => Page::SIZE
        ];
    }
}
