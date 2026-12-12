<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\ORM\QueryBuilder;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Domain\Link\Port\ReminderTokenFinder;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Repository of the API keys, and the adapter of ReminderTokenFinder.
 *
 * @extends ServiceEntityRepository<LinkApiKey>
 *
 * @author Florian Trayon
 */
final class LinkApiKeyRepository extends ServiceEntityRepository implements ReminderTokenFinder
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

    /**
     * Finds the keys expiring after `$from`, up to `$until` included, with their link (see ApiKeyExpirationNotice).
     *
     * @return LinkApiKey[]
     *
     * @author Claude
     */
    public function findExpiringBetween(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        /** @var LinkApiKey[] */
        return $this->createQueryBuilder('apiKey')
            ->addSelect('link')
            ->join('apiKey.link', 'link')
            ->where('apiKey.expiresAt > :from')
            ->andWhere('apiKey.expiresAt <= :until')
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('until', $until, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();
    }

    public function findApiKeysByReminderToken(string $tokenHash): array
    {
        /** @var LinkApiKey[] */
        return $this->createQueryBuilder('apiKey')
            ->addSelect('link')
            ->join('apiKey.link', 'link')
            ->where('apiKey.reminderToken = :token')
            ->setParameter('token', $tokenHash)
            ->orderBy('link.slug')
            ->getQuery()
            ->getResult();
    }
}
