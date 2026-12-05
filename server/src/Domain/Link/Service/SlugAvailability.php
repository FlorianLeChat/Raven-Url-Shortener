<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Exception\SlugTaken;

/**
 * Tells whether a custom slug is still free, for the slug check of the front-end and before a link takes it.
 */
final readonly class SlugAvailability
{
    public function __construct(
        private LinkRepository $repository
    ) {
    }

    /**
     * Tells whether no link uses the slug yet.
     */
    public function isAvailable(string $slug): bool
    {
        return !$this->repository->isSlugTaken($slug);
    }

    /**
     * @throws SlugTaken When another link already uses the slug.
     */
    public function ensureAvailable(string $slug): void
    {
        if (!$this->isAvailable($slug)) {
            throw new SlugTaken($slug);
        }
    }
}
