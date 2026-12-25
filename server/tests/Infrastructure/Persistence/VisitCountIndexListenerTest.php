<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence;

use Doctrine\DBAL\Schema\Index;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Trust\Entity\TrustRequest;
use App\Domain\Statistics\Entity\VisitCount;
use Doctrine\DBAL\Schema\Index\IndexedColumn;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the indexes the mapping generates, without VisitCountIndexListener touching the other entities.
 *
 * @author Claude
 */
final class VisitCountIndexListenerTest extends KernelTestCase
{
    /**
     * Lists the columns of each index generated for an entity.
     *
     * @param class-string $entity
     * @return list<string[]>
     *
     * @author Claude
     */
    private static function listIndexedColumns(string $entity): array
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $metadata = $entityManager->getClassMetadata($entity);
        $schema = new SchemaTool($entityManager)->getSchemaFromMetadata([$metadata]);
        $indexes = $schema->getTable($metadata->getTableName())->getIndexes();

        return array_values(array_map(static fn (Index $index): array => array_map(
            static fn (IndexedColumn $column): string => $column->getColumnName()->getIdentifier()->getValue(),
            $index->getIndexedColumns()
        ), $indexes));
    }

    public function testLinkIndex(): void
    {
        $columns = self::listIndexedColumns(VisitCount::class);

        self::assertNotContains(['link_id'], $columns);
        self::assertContains(['day'], $columns);
        self::assertContains(
            ['link_id', 'day', 'browser', 'operating_system', 'device', 'referrer_host'],
            $columns
        );
        self::assertContains(['link_id'], self::listIndexedColumns(TrustRequest::class));
    }
}
