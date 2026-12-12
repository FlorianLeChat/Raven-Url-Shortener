<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use App\Domain\Link\Entity\Link;

/**
 * One page of the links an administrator searched, with the number of links matching the search on every page.
 *
 * @author Claude
 */
final readonly class LinkPage
{
    /**
     * @param Link[] $links
     */
    public function __construct(
        public array $links,
        public int $total,
        public int $page,
        public int $pageSize
    ) {
    }
}
