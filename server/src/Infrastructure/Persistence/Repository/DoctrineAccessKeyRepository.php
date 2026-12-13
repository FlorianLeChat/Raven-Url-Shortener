<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Domain\Shared\SecretKey;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\AccessKey\Port\AccessKeyRepository;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the access keys.
 *
 * @extends ServiceEntityRepository<AccessKey>
 */
final class DoctrineAccessKeyRepository extends ServiceEntityRepository implements AccessKeyRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AccessKey::class);
    }

    /**
     * Finds the key by the hash of its clear value, through the unique index of the hashes.
     */
    public function findOneByPlainKey(string $plainKey): ?AccessKey
    {
        return $this->findOneBy(['key' => SecretKey::hash($plainKey)]);
    }

    /**
     * Finds the keys neither revoked nor expired.
     *
     * @return AccessKey[]
     */
    public function findActive(): array
    {
        $query = $this->createQueryBuilder('accessKey');
        $query->where('accessKey.revokedAt IS NULL')
            ->andWhere('accessKey.expiresAt IS NULL OR accessKey.expiresAt > :now')
            ->setParameter('now', new DateTimeImmutable(), Types::DATETIMETZ_IMMUTABLE);

        /** @var AccessKey[] */
        return $query->getQuery()->getResult();
    }

    public function findAllNewestFirst(): array
    {
        return $this->findBy([], ['createdAt' => 'DESC']);
    }

    /**
     * Reads the active keys and looks for `admin` in their capabilities, a JSON column no portable query reads.
     *  An instance holds a handful of keys, so the scan stays small.
     *
     * @author Claude
     */
    public function hasActiveAdminKey(): bool
    {
        foreach ($this->findActive() as $accessKey) {
            if (in_array(AccessKeyCapability::Admin->value, $accessKey->capabilities, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(AccessKey $accessKey): void
    {
        $this->getEntityManager()->persist($accessKey);
        $this->getEntityManager()->flush();
    }
}
