<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Port\LinkRepository;
use App\Domain\Report\Enum\ReportStatus;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Link\Port\ApiKeyRepository;
use Doctrine\ORM\Mapping\MappingException;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;
use Symfony\Component\Routing\Requirement\Requirement;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;

/**
 * Doctrine storage of the links.
 *
 * @extends ServiceEntityRepository<Link>
 */
final class DoctrineLinkRepository extends ServiceEntityRepository implements LinkRepository
{
    /**
     * A UUID v7, the format of the link identifiers.
     */
    private const string UUID_PATTERN = '{^' . Requirement::UUID_V7 . '$}D';

    public function __construct(ManagerRegistry $registry, private readonly ApiKeyRepository $apiKeys)
    {
        parent::__construct($registry, Link::class);
    }

    /**
     * Loads the API key, the webhook and the MQTT broker in the same query (see LinkKeysJoin):
     *  every visit reads the destinations.
     */
    public function findOneByIdentifier(string $identifier): ?Link
    {
        $isId = preg_match(self::UUID_PATTERN, $identifier) === 1;
        $query = LinkKeysJoin::apply($this->createQueryBuilder('link'), 'link');

        if ($isId) {
            $query->where('link.id = :id')->setParameter('id', Uuid::fromString($identifier), UuidType::NAME);
        } else {
            $query->where('link.slug = :slug')->setParameter('slug', $identifier);
        }

        /** @var Link|null */
        return $query->getQuery()->getOneOrNullResult();
    }

    /**
     * Finds the links whose target URL is on the host or one of its subdomains, the oldest first, for the
     *  administrator (see LinkCommand). The database narrows the links to the URLs holding the host anywhere,
     *  without an index: the host of each URL is then compared, so `example.com` matches neither
     *  `notexample.com` nor `example.com.evil.net`.
     *
     * @param string $host Lowercase host, made of letters, digits, dots and dashes: none is a `LIKE` wildcard.
     * @return Link[]
     */
    public function findByHost(string $host): array
    {
        /** @var Link[] $candidates */
        $candidates = LinkKeysJoin::apply($this->createQueryBuilder('link'), 'link')
            ->where('LOWER(link.url) LIKE :host')
            ->setParameter('host', '%' . $host . '%')
            ->orderBy('link.createdAt', 'ASC')
            ->getQuery()
            ->getResult();

        return array_values(array_filter($candidates, static function (Link $link) use ($host): bool {
            $linkHost = strtolower((string) parse_url($link->url, PHP_URL_HOST));

            return $linkHost === $host || str_ends_with($linkHost, '.' . $host);
        }));
    }

    public function isSlugTaken(string $slug): bool
    {
        return $this->count(['slug' => $slug]) > 0;
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     */
    public function save(Link $link): void
    {
        $this->getEntityManager()->persist($link);
        $this->getEntityManager()->flush();
    }

    /**
     * Lists the table and the column of each association joining an entity to a link, from its owning side.
     *
     * @return list<array{string, string}>
     *
     * @author Claude
     */
    private function getLinkJoinColumns(): array
    {
        $joinColumns = [];

        foreach ($this->getEntityManager()->getMetadataFactory()->getAllMetadata() as $metadata) {
            foreach ($metadata->getAssociationMappings() as $mapping) {
                if ($mapping instanceof ToOneOwningSideMapping && $mapping->targetEntity === Link::class) {
                    $joinColumns[] = [$metadata->getTableName(), $mapping->joinColumns[0]->name];
                }
            }
        }

        return $joinColumns;
    }

    /**
     * Lists the columns of the table of the links: those of its fields, then those joining it to other entities, such
     *  as its API key.
     *
     * @return string[]
     *
     * @author Claude
     */
    private function getLinkColumns(): array
    {
        $metadata = $this->getEntityManager()->getClassMetadata(Link::class);
        $columns = $metadata->getColumnNames();

        foreach ($metadata->getAssociationMappings() as $mapping) {
            if ($mapping instanceof ToOneOwningSideMapping) {
                $columns[] = $mapping->joinColumns[0]->name;
            }
        }

        return $columns;
    }

    /**
     * Copies the row of the link under the new identifier, moves every join column referring to it, then deletes
     *  the former row. The former row holds a placeholder slug meanwhile, since the slug is unique.
     * @throws MappingException
     * @throws Exception
     *
     * @author Claude
     */
    private function moveLink(Link $link, Uuid $id): void
    {
        $connection = $this->getEntityManager()->getConnection();
        $metadata = $this->getEntityManager()->getClassMetadata(Link::class);
        $table = $metadata->getTableName();
        $idColumn = $metadata->getSingleIdentifierColumnName();
        $slugColumn = $metadata->getColumnName('slug');
        $columns = $this->getLinkColumns();
        $copiedValues = array_map(static fn (string $column): string => match ($column) {
            $idColumn => ':newId',
            $slugColumn => ':slug',
            default => $column
        }, $columns);
        $ids = ['newId' => $id, 'oldId' => $link->id];
        $idTypes = ['newId' => UuidType::NAME, 'oldId' => UuidType::NAME];

        $connection->executeStatement(
            sprintf('UPDATE %s SET %s = :placeholder WHERE %s = :oldId', $table, $slugColumn, $idColumn),
            ['placeholder' => $id->toRfc4122(), 'oldId' => $link->id],
            $idTypes
        );
        $connection->executeStatement(
            sprintf(
                'INSERT INTO %1$s (%2$s) SELECT %3$s FROM %1$s WHERE %4$s = :oldId',
                $table,
                implode(', ', $columns),
                implode(', ', $copiedValues),
                $idColumn
            ),
            $ids + ['slug' => $link->slug],
            $idTypes
        );

        foreach ($this->getLinkJoinColumns() as [$joinTable, $joinColumn]) {
            $connection->executeStatement(
                sprintf('UPDATE %1$s SET %2$s = :newId WHERE %2$s = :oldId', $joinTable, $joinColumn),
                $ids,
                $idTypes
            );
        }

        $connection->executeStatement(
            sprintf('DELETE FROM %s WHERE %s = :oldId', $table, $idColumn),
            ['oldId' => $link->id],
            $idTypes
        );
    }

    /**
     * Written in SQL, in one transaction, since Doctrine never changes an identifier (see moveLink()). The entity
     *  manager is then cleared, so no entity holding the former identifier is flushed afterwards.
     * @throws MappingException
     * @throws Exception
     *
     * @author Claude
     */
    public function replaceId(Link $link, Uuid $id): Link
    {
        $this->getEntityManager()->getConnection()->transactional(fn () => $this->moveLink($link, $id));
        $this->getEntityManager()->clear();

        return $this->findOneByIdentifier($id->toRfc4122()) ?? $link;
    }

    /**
     * Written in SQL: DQL has no `RETURNING`, which gives the new count without a second query
     *  (PostgreSQL, SQLite 3.35+).
     * @throws Exception
     */
    public function incrementVisits(Link $link): ?int
    {
        $sql = 'UPDATE link SET visits = visits + 1, visited_at = :now
            WHERE id = :id AND visits < max_visits
            RETURNING visits';

        $visits = $this->getEntityManager()->getConnection()->executeQuery(
            $sql,
            ['now' => new DateTimeImmutable(), 'id' => $link->id],
            ['now' => Types::DATETIMETZ_IMMUTABLE, 'id' => UuidType::NAME]
        )->fetchOne();

        return is_numeric($visits) ? (int) $visits : null;
    }

    /**
     * Written in SQL for `EXISTS` and `RETURNING`.
     * @throws Exception
     */
    public function updateReported(Link $link): void
    {
        $sql = 'UPDATE link SET reported = EXISTS (
                SELECT 1 FROM report WHERE report.link_id = link.id AND report.status = :pending
            )
            WHERE id = :id
            RETURNING reported';

        $reported = $this->getEntityManager()->getConnection()->executeQuery(
            $sql,
            ['pending' => ReportStatus::Pending->value, 'id' => $link->id],
            ['id' => UuidType::NAME]
        )->fetchOne();

        $link->reported = (bool) $reported;
    }

    /**
     * A single DQL update rather than a flush: a flush after a counted visit would write back the visit count
     *  the entity holds (see incrementVisits()).
     */
    public function updatePassword(Link $link, string $hashedPassword): void
    {
        $this->createQueryBuilder('link')
            ->update()
            ->set('link.password', ':password')
            ->where('link.id = :id')
            ->setParameter('password', $hashedPassword)
            ->setParameter('id', $link->id, UuidType::NAME)
            ->getQuery()
            ->execute();
    }

    /**
     * @throws UniqueConstraintViolationException|ORMException
     *
     * @author Claude
     */
    public function releaseApiKey(Link $link): void
    {
        $apiKeys = $link->apiKey !== null ? [$link->apiKey] : [];

        $this->apiKeys->lock($apiKeys, function () use ($link, $apiKeys): void {
            $link->apiKey = null;

            $this->save($link);
            $this->apiKeys->removeEmptied($apiKeys);
        });
    }

    /**
     * Deletes the links and the API keys they leave without any link, in one transaction holding these keys, so two
     *  links deleted at once never leave their key behind.
     * @throws UniqueConstraintViolationException|ORMException
     *
     * @author Claude
     */
    public function remove(Link ...$links): void
    {
        $apiKeys = [];

        foreach ($links as $link) {
            if ($link->apiKey !== null) {
                $apiKeys[$link->apiKey->id->toRfc4122()] = $link->apiKey;
            }
        }

        $this->apiKeys->lock(array_values($apiKeys), function () use ($links, $apiKeys): void {
            array_walk($links, $this->getEntityManager()->remove(...));

            $this->getEntityManager()->flush();
            $this->apiKeys->removeEmptied(array_values($apiKeys));
        });
    }
}
