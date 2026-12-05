<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Repository of the webhooks of the links. Their failures are counted by LinkEventFailureCounter.
 *
 * @extends ServiceEntityRepository<LinkWebhook>
 */
final class LinkWebhookRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LinkWebhook::class);
    }
}
