<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use Closure;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\QueryBuilder;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\NoResultException;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Link\Port\ApiKeyRepository;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the API keys and of the links each one manages.
 *
 * @extends ServiceEntityRepository<LinkApiKey>
 *
 * @author Claude
 */
final class DoctrineApiKeyRepository extends ServiceEntityRepository implements ApiKeyRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LinkApiKey::class);
    }

    /**
     * @throws NonUniqueResultException
     *
     * @author Claude
     */
    public function findByHash(string $hash): ?LinkApiKey
    {
        /** @var LinkApiKey|null */
        return $this->createQueryBuilder('apiKey')
            ->addSelect('webhook', 'broker')
            ->leftJoin('apiKey.webhook', 'webhook')
            ->leftJoin('apiKey.mqttBroker', 'broker')
            ->where('apiKey.key = :hash')
            ->setParameter('hash', $hash)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Starts a query on the links the key manages.
     *
     * @author Claude
     */
    private function createLinkQuery(LinkApiKey $apiKey): QueryBuilder
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->from(Link::class, 'link')
            ->where('link.apiKey = :apiKey')
            ->setParameter('apiKey', $apiKey->id, UuidType::NAME);
    }

    /**
     * @throws NoResultException|NonUniqueResultException
     *
     * @author Claude
     */
    public function countLinks(LinkApiKey $apiKey): int
    {
        return (int) $this->createLinkQuery($apiKey)->select('COUNT(link.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * @throws NoResultException|NonUniqueResultException
     *
     * @author Claude
     */
    public function isManaging(LinkApiKey $apiKey, Link $link): bool
    {
        return (int) $this->createLinkQuery($apiKey)
            ->select('COUNT(link.id)')
            ->andWhere('link.id = :link')
            ->setParameter('link', $link->id, UuidType::NAME)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function findLinks(LinkApiKey $apiKey, int $offset, int $limit): array
    {
        /** @var Link[] */
        return $this->createLinkQuery($apiKey)
            ->select('link')
            ->orderBy('link.createdAt', 'DESC')
            ->addOrderBy('link.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     *
     * @author Claude
     */
    public function save(LinkApiKey $apiKey): void
    {
        $this->getEntityManager()->persist($apiKey);
        $this->getEntityManager()->flush();
    }

    /**
     * Locks the rows of the keys for writing (`SELECT ... FOR UPDATE`), always in the order of their identifiers, so
     *  two requests holding the same keys wait for each other rather than block each other. SQLite, which the tests run
     *  on, has a single writer and ignores the lock. An `IN` list does not convert the identifiers by itself.
     * @throws DBALException When the transaction cannot start or end; what the operation throws passes through.
     *
     * @author Claude
     */
    public function lock(array $apiKeys, Closure $operation): mixed
    {
        $connection = $this->getEntityManager()->getConnection();
        $ids = array_map(static fn (LinkApiKey $apiKey): mixed
            => $connection->convertToDatabaseValue($apiKey->id, UuidType::NAME), $apiKeys);

        return $connection->transactional(function () use ($ids, $operation): mixed {
            if ($ids === []) {
                return $operation();
            }

            $this->createQueryBuilder('apiKey')
                ->select('apiKey.id')
                ->where('apiKey.id IN (:ids)')
                ->setParameter('ids', $ids)
                ->orderBy('apiKey.id')
                ->getQuery()
                ->setLockMode(LockMode::PESSIMISTIC_WRITE)
                ->getResult();

            return $operation();
        });
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     * @throws NoResultException|NonUniqueResultException
     *
     * @author Claude
     */
    public function removeEmptied(array $apiKeys): void
    {
        foreach ($apiKeys as $apiKey) {
            if ($this->countLinks($apiKey) === 0) {
                $this->getEntityManager()->remove($apiKey);
            }
        }

        $this->getEntityManager()->flush();
    }
}
