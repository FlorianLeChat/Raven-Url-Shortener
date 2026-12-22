<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use Closure;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\ApiKeyRepository;

/**
 * API key storage of the domain tests: it holds links, whose keys are the stored ones. `$meanwhile` runs once a lock
 *  is taken, before the locked operation, as another request ending just before would.
 *
 * @author Claude
 */
final class InMemoryApiKeyRepository implements ApiKeyRepository
{
    public ?Closure $meanwhile = null;

    /**
     * @param Link[] $links
     *
     * @author Claude
     */
    public function __construct(private readonly array $links)
    {
    }

    /**
     * Lists the links the key manages.
     *
     * @return list<Link>
     *
     * @author Claude
     */
    private function getLinks(LinkApiKey $apiKey): array
    {
        return array_values(array_filter($this->links, static fn (Link $link): bool => $link->apiKey === $apiKey));
    }

    public function findByHash(string $hash): ?LinkApiKey
    {
        $keys = array_filter(array_map(static fn (Link $link): ?LinkApiKey => $link->apiKey, $this->links));

        return array_find($keys, static fn (LinkApiKey $apiKey): bool => $apiKey->key === $hash);
    }

    public function countLinks(LinkApiKey $apiKey): int
    {
        return count($this->getLinks($apiKey));
    }

    public function isManaging(LinkApiKey $apiKey, Link $link): bool
    {
        return in_array($link, $this->getLinks($apiKey), true);
    }

    public function findLinks(LinkApiKey $apiKey, int $offset, int $limit): array
    {
        return array_slice($this->getLinks($apiKey), $offset, $limit);
    }

    public function save(LinkApiKey $apiKey): void
    {
    }

    public function lock(array $apiKeys, Closure $operation): mixed
    {
        if ($this->meanwhile !== null) {
            ($this->meanwhile)();
        }

        return $operation();
    }

    public function removeEmptied(array $apiKeys): void
    {
    }
}
