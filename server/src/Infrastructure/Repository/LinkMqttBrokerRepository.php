<?php

declare(strict_types=1);

namespace App\Infrastructure\Repository;

use App\Domain\Entity\LinkMqttBroker;
use Doctrine\Persistence\ManagerRegistry;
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
