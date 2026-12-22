<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use Closure;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;

/**
 * Storage of the API keys of the links, and of which links each key manages. Every count and list is read from the
 *  storage, never from the entities in memory.
 *
 * @author Claude
 */
interface ApiKeyRepository
{
    /**
     * Finds the key of this hash, with its webhook and its MQTT broker.
     *
     * @author Claude
     */
    public function findByHash(string $hash): ?LinkApiKey;

    /**
     * Counts the links the key manages, zero once the key is deleted.
     *
     * @author Claude
     */
    public function countLinks(LinkApiKey $apiKey): int;

    /**
     * Tells whether the key still manages the link: another request may have moved the link meanwhile.
     *
     * @author Claude
     */
    public function isManaging(LinkApiKey $apiKey, Link $link): bool;

    /**
     * Lists a page of the links the key manages, the most recent first.
     *
     * @return Link[]
     *
     * @author Claude
     */
    public function findLinks(LinkApiKey $apiKey, int $offset, int $limit): array;

    /**
     * Writes the change of the key.
     *
     * @author Claude
     */
    public function save(LinkApiKey $apiKey): void;

    /**
     * Runs the operation in one transaction holding the keys, so no other request adds a link to them, takes one
     *  from them or deletes them meanwhile. An exception thrown by the operation cancels its writes.
     *
     * @template T
     * @param LinkApiKey[] $apiKeys
     * @param Closure(): T $operation
     * @return T
     *
     * @author Claude
     */
    public function lock(array $apiKeys, Closure $operation): mixed;

    /**
     * Deletes the keys that manage no link any more, with their webhook, their MQTT broker and their reminder
     *  address, and leaves the others. Call it within lock().
     *
     * @param LinkApiKey[] $apiKeys
     *
     * @author Claude
     */
    public function removeEmptied(array $apiKeys): void;
}
