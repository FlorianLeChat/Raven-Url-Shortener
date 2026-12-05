<?php

declare(strict_types=1);

namespace App\Domain\Service;

use App\Domain\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Infrastructure\Repository\LinkRepository;

/**
 * Checks the availability of a custom slug before the link is created.
 */
final readonly class CheckSlugService
{
    private LinkRepository $repository;

    public function __construct(
        private EntityManagerInterface $entityManager
    ) {
        $this->repository = $this->entityManager->getRepository(Link::class);
    }

    /**
     * Tells whether no link uses the slug yet.
     */
    public function checkSlug(string $slug): bool
    {
        $result = $this->repository->findOneBy(['slug' => $slug]);

        return empty($result);
    }
}
