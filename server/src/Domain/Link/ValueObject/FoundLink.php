<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use App\Domain\Link\Entity\Link;

/**
 * Link found by the search of the administrators, with every visit the statistics keep of it: the count of the link
 *  itself only runs under a visit limit (see Link::$visits).
 *
 * @author Claude
 */
final readonly class FoundLink
{
    public function __construct(
        public Link $link,
        public int $totalVisits
    ) {
    }
}
