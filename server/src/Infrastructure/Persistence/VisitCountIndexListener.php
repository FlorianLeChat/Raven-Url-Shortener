<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use Doctrine\ORM\Tools\ToolEvents;
use App\Domain\Statistics\Entity\VisitCount;
use Doctrine\ORM\Tools\Event\GenerateSchemaTableEventArgs;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;

/**
 * Takes the index Doctrine gives every foreign key off the link of the visit counts. The unique index of the groups
 *  starts with the same column and serves the same reads, so the other one only slowed each new group down. The mapping
 *  has no option to leave it out, and a generated migration would add it again.
 *
 * @author Claude
 */
#[AsDoctrineListener(event: ToolEvents::postGenerateSchemaTable)]
final readonly class VisitCountIndexListener
{
    /**
     * Drops the index whose only column is the link.
     *
     * @author Claude
     */
    public function postGenerateSchemaTable(GenerateSchemaTableEventArgs $event): void
    {
        if ($event->getClassMetadata()->getName() !== VisitCount::class) {
            return;
        }

        $table = $event->getClassTable();

        foreach ($table->getIndexes() as $name => $index) {
            $columns = $index->getIndexedColumns();

            if (count($columns) === 1 && $columns[0]->getColumnName()->getIdentifier()->getValue() === 'link_id') {
                $table->dropIndex($name);
            }
        }
    }
}
