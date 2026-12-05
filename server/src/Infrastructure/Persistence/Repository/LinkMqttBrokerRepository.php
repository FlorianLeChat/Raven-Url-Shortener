<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Link\Entity\LinkMqttBroker;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Repository of the MQTT brokers of the links. Their failures are counted by LinkEventFailureCounter.
 *
 * @extends ServiceEntityRepository<LinkMqttBroker>
 */
final class LinkMqttBrokerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LinkMqttBroker::class);
    }
}
