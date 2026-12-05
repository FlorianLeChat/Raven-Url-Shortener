<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Repository of the API keys.
 *
 * @extends ServiceEntityRepository<LinkApiKey>
 */
final class LinkApiKeyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LinkApiKey::class);
    }

    /**
     * Starts a query on the keys with their link, their webhook and their MQTT broker, loaded at once.
     */
    private function createDestinationQuery(): QueryBuilder
    {
        return $this->createQueryBuilder('apiKey')
            ->addSelect('link', 'webhook', 'broker')
            ->join('apiKey.link', 'link')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker');
    }

    /**
     * Lists the keys holding a webhook or an MQTT broker, the oldest first, for the administrator
     *  (see DestinationCommand).
     *
     * @return LinkApiKey[]
     */
    public function findWithDestinations(): array
    {
        /** @var LinkApiKey[] */
        return $this->createDestinationQuery()
            ->where('webhook.id IS NOT NULL OR broker.id IS NOT NULL')
            ->orderBy('apiKey.createdAt', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Finds the key holding the webhook or the MQTT broker of the identifier.
     */
    public function findByDestination(Uuid $destinationId): ?LinkApiKey
    {
        /** @var LinkApiKey|null */
        return $this->createDestinationQuery()
            ->where('webhook.id = :id OR broker.id = :id')
            ->setParameter('id', $destinationId, UuidType::NAME)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
