<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the settings of the instance, in a single row read by its primary key.
 *
 * @extends ServiceEntityRepository<InstanceSettings>
 *
 * @author Claude
 */
final class DoctrineInstanceSettingsRepository extends ServiceEntityRepository implements InstanceSettingsRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InstanceSettings::class);
    }

    public function get(): InstanceSettings
    {
        return $this->find(InstanceSettings::ID) ?? new InstanceSettings();
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(InstanceSettings $settings): void
    {
        $this->getEntityManager()->persist($settings);
        $this->getEntityManager()->flush();
    }

    public function consumeSetupToken(string $tokenHash, DateTimeImmutable $now): bool
    {
        $updated = $this->createQueryBuilder('settings')
            ->update()
            ->set('settings.setupToken', 'NULL')
            ->set('settings.setupTokenExpiresAt', 'NULL')
            ->where('settings.id = :id')
            ->andWhere('settings.setupToken = :tokenHash')
            ->andWhere('settings.setupTokenExpiresAt > :now')
            ->setParameter('id', InstanceSettings::ID)
            ->setParameter('tokenHash', $tokenHash)
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->execute();

        return $updated === 1;
    }
}
