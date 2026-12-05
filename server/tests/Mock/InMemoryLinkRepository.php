<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\LinkRepository;

/**
 * Link storage of the domain tests, held in memory and keyed by slug. It stores no report:
 *  updateReported() leaves the flag of the link as it is.
 */
final class InMemoryLinkRepository implements LinkRepository
{
    /**
     * @var array<string, Link>
     */
    private array $links = [];

    public function findOneByIdentifier(string $identifier): ?Link
    {
        $matches = array_filter($this->links, static fn (Link $link): bool
            => $link->slug === $identifier || (string) $link->id === $identifier);

        return array_values($matches)[0] ?? null;
    }

    public function isSlugTaken(string $slug): bool
    {
        return isset($this->links[$slug]);
    }

    public function save(Link $link): void
    {
        $this->links = array_filter($this->links, static fn (Link $stored): bool => $stored !== $link);
        $this->links[$link->slug] = $link;
    }

    public function remove(Link $link): void
    {
        unset($this->links[$link->slug]);
    }

    public function removeApiKey(LinkApiKey $apiKey): void
    {
        $apiKey->link->apiKey = null;
    }

    public function incrementVisits(Link $link): ?int
    {
        if ($link->hasReachedMaxVisits()) {
            return null;
        }

        return ++$link->visits;
    }

    public function updateReported(Link $link): void
    {
    }

    public function updatePassword(Link $link, string $hashedPassword): void
    {
        $link->password = $hashedPassword;
    }
}
