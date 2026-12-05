<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Counts the failures in a row of the destinations of the link creators: the webhooks and the MQTT brokers.
 * The count is written by its own query, never by a flush: a test of a destination runs during a request, where
 *  a flush would also write whatever else the request changed, and the worker that delivers the events
 *  (see LinkEventDeliveryHandler) holds a copy of the destination, not the entity.
 * A destination deleted meanwhile is left alone.
 */
final readonly class LinkEventFailureCounter
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * Runs an update of the failures of the destination.
     *
     * @param class-string $entityClass LinkWebhook or LinkMqttBroker.
     */
    private function update(string $entityClass, Uuid $id, string $failures): void
    {
        $this->entityManager->createQueryBuilder()
            ->update($entityClass, 'destination')
            ->set('destination.failures', $failures)
            ->where('destination.id = :id')
            ->setParameter('id', $id, UuidType::NAME)
            ->getQuery()
            ->execute();
    }

    /**
     * Counts one more failure of the destination.
     *
     * @param class-string $entityClass
     */
    public function increment(string $entityClass, Uuid $id): void
    {
        $this->update($entityClass, $id, 'destination.failures + 1');
    }

    /**
     * Clears the failures of the destination after a success, which enables it again.
     *
     * @param class-string $entityClass
     */
    public function reset(string $entityClass, Uuid $id): void
    {
        $this->update($entityClass, $id, '0');
    }
}
