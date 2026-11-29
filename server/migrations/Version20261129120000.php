<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the visit limit of the links: the visits counted, the limit and what happens once it is reached.
 * The existing links have no limit.
 */
final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the visit limit of the links';
    }

    /**
     * Adds the columns, with their defaults: no visit counted, no limit, and `expire` as the action.
     */
    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.'
        );

        $this->addSql('ALTER TABLE link ADD visits INT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE link ADD max_visits INT DEFAULT NULL');
        $this->addSql("ALTER TABLE link ADD max_visits_action VARCHAR(10) DEFAULT 'expire' NOT NULL");
    }

    /**
     * Drops the columns: the links lose their visit limit.
     */
    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.'
        );

        $this->addSql('ALTER TABLE link DROP visits');
        $this->addSql('ALTER TABLE link DROP max_visits');
        $this->addSql('ALTER TABLE link DROP max_visits_action');
    }
}
