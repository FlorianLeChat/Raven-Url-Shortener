<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Link\Entity\Link;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Link\Exception\SlugTaken;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Tells whether a custom slug is still free, for the slug check of the front-end and before a link takes it.
 */
final readonly class SlugAvailability
{
    public function __construct(
        private LinkRepository $repository,
        private ValidatorInterface $validator
    ) {
    }

    /**
     * Tells whether no link uses the slug yet.
     */
    private function isAvailable(string $slug): bool
    {
        return !$this->repository->isSlugTaken($slug);
    }

    /**
     * Tells whether the slug is free, once it is known to be a slug a link could take: an empty or malformed
     *  value is refused rather than answered as available.
     * @throws ValidationFailed When the value breaks a constraint of the slug of a link.
     */
    public function checkAvailability(string $slug): bool
    {
        $link = new Link();
        $link->slug = $slug;

        ValidationFailed::throwOnViolations($this->validator->validateProperty($link, 'slug'));

        return $this->isAvailable($slug);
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
