<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Enum\LinkSort;
use App\Domain\Link\Enum\LinkState;
use App\Domain\Link\ValueObject\FoundLink;

/**
 * Search of the links of the instance, for the administrators.
 *
 * @author Claude
 */
interface LinkSearch
{
    /**
     * Finds the links whose slug or target URL holds the query, case ignored, or whose UUID is the query, in the
     *  given order, with their visits, their API key, their webhook and their MQTT broker. Links that tie on their
     *  visits come the most recent first. An empty query matches every link,
     *  and only the links in the state are kept when one is given.
     *
     * @return FoundLink[]
     *
     * @author Claude
     */
    public function search(string $query, ?LinkState $state, LinkSort $sort, int $offset, int $limit): array;

    /**
     * Counts the links search() matches with the query and the state, on every page.
     *
     * @author Claude
     */
    public function countMatches(string $query, ?LinkState $state): int;
}
