<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use Doctrine\ORM\QueryBuilder;

/**
 * Adds to a query of links the API key, the webhook and the MQTT broker of each link, in the same query: Doctrine would
 *  otherwise load each of them with a query of its own when it is read.
 *  The joined entities are aliased `apiKey`, `webhook` and `broker`.
 *
 * @author Claude
 */
final class LinkKeysJoin
{
    /**
     * Returns the query with the joins, the links being selected under `$alias`.
     *
     * @author Claude
     */
    public static function apply(QueryBuilder $query, string $alias): QueryBuilder
    {
        return $query
            ->addSelect('apiKey', 'webhook', 'broker')
            ->leftJoin($alias . '.apiKey', 'apiKey')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker');
    }
}
