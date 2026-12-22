<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkState;

/**
 * Search of the links of the instance, for the administrators.
 *
 * @author Claude
 */
interface LinkSearch
{
    /**
     * Finds the links whose slug or target URL holds the query, case ignored, or whose UUID is the query, the most
     *  recent first, with their API key, their webhook and their MQTT broker. An empty query matches every link,
     *  and only the links in the state are kept when one is given.
     *
     * @return Link[]
     *
     * @author Claude
     */
    public function search(string $query, ?LinkState $state, int $offset, int $limit): array;

    /**
     * Counts the links search() matches with the query and the state, on every page.
     *
     * @author Claude
     */
    public function countMatches(string $query, ?LinkState $state): int;
}
