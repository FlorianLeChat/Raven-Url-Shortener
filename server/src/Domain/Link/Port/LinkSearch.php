<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Entity\Link;

/**
 * Search of the links of the instance, for the administrators.
 *
 * @author Claude
 */
interface LinkSearch
{
    /**
     * Finds the links whose slug or target URL holds the query, case ignored, or whose UUID is the query, the most
     *  recent first, with their API key, their webhook and their MQTT broker. An empty query matches every link.
     *
     * @return Link[]
     *
     * @author Claude
     */
    public function search(string $query, int $offset, int $limit): array;

    /**
     * Counts the links search() matches with the query, on every page.
     *
     * @author Claude
     */
    public function countMatches(string $query): int;
}
