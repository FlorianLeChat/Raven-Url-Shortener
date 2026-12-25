<?php

declare(strict_types=1);

namespace App\Tests\Mock;

use ReflectionProperty;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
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

    public function isSlugTaken(string $slug, bool $canReuse = false): bool
    {
        return isset($this->links[$slug]);
    }

    public function save(Link $link): void
    {
        $this->links = array_filter($this->links, static fn (Link $stored): bool => $stored !== $link);
        $this->links[$link->slug] = $link;
    }

    public function remove(Link ...$links): void
    {
        foreach ($links as $link) {
            unset($this->links[$link->slug]);
        }
    }

    public function releaseApiKey(Link $link): void
    {
        $link->apiKey = null;

        $this->save($link);
    }

    /**
     * Stores a copy of the link under the new identifier in place of the link.
     *
     * @author Claude
     */
    public function replaceId(Link $link, Uuid $id): Link
    {
        $copy = clone $link;
        new ReflectionProperty(Link::class, 'id')->setValue($copy, $id);

        $this->save($copy);
        $this->links = array_filter($this->links, static fn (Link $stored): bool => $stored !== $link);

        return $copy;
    }

    public function incrementVisits(Link $link): ?int
    {
        if ($link->hasReachedMaxVisits()) {
            return null;
        }

        return ++$link->visits;
    }

    public function updateReported(?Link $link = null): void
    {
    }

    public function updatePassword(Link $link, string $hashedPassword): void
    {
        $link->password = $hashedPassword;
    }
}
