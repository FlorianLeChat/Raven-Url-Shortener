<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Port\RetiredSlugs;
use App\Domain\Link\Entity\RetiredSlug;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Storage of the slugs no link may take again (see DoctrineLinkRepository, which fills it as the links give them up).
 *
 * @extends ServiceEntityRepository<RetiredSlug>
 *
 * @author Claude
 */
final class RetiredSlugRepository extends ServiceEntityRepository implements RetiredSlugs
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RetiredSlug::class);
    }

    /**
     * Tells whether a link gave up the slug.
     *
     * @author Claude
     */
    public function isRetired(string $slug): bool
    {
        return $this->count(['slugHash' => RetiredSlug::hash($slug)]) > 0;
    }

    /**
     * Retires the slug at once. Written in SQL for `ON CONFLICT`: two concurrent changes of a link may give up the
     *  same slug (PostgreSQL, SQLite 3.24+).
     * @throws Exception
     *
     * @author Claude
     */
    public function retire(string $slug): void
    {
        $retiredSlug = new RetiredSlug($slug);

        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO retired_slug (slug_hash, retired_at) VALUES (:hash, :date) ON CONFLICT (slug_hash) DO NOTHING',
            ['hash' => $retiredSlug->slugHash, 'date' => $retiredSlug->retiredAt],
            ['date' => Types::DATETIMETZ_IMMUTABLE]
        );
    }

    public function release(string $slug): bool
    {
        $released = $this->createQueryBuilder('retiredSlug')
            ->delete()
            ->where('retiredSlug.slugHash = :hash')
            ->setParameter('hash', RetiredSlug::hash($slug))
            ->getQuery()
            ->execute();

        return $released === 1;
    }
}
