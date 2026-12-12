<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Creates the table of the trust requests, in which the owner of a link asks the administrator to trust it.
 *  Deleting a link deletes its requests.
 *
 * @author Claude
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create the trust requests of the links';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql(<<<'SQL'
            CREATE TABLE trust_request (
                id UUID NOT NULL,
                reason VARCHAR(500) NOT NULL,
                status VARCHAR(10) DEFAULT 'pending' NOT NULL,
                reviewed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                link_id UUID NOT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('CREATE INDEX IDX_A8F1AC83ADA40271 ON trust_request (link_id)');
        $this->addSql('CREATE INDEX trust_request_status_idx ON trust_request (status)');
        $this->addSql(
            'ALTER TABLE trust_request ADD CONSTRAINT FK_A8F1AC83ADA40271'
            . ' FOREIGN KEY (link_id) REFERENCES link (id) ON DELETE CASCADE NOT DEFERRABLE'
        );
    }

    /**
     * Drops the table with the requests it holds.
     *
     * @author Claude
     */
    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('DROP TABLE trust_request');
    }

    /**
     * Stops the migration on any database but PostgreSQL, the production database its SQL is written for.
     *
     * @throws Exception When the platform of the connection cannot be determined.
     *
     * @author Claude
     */
    private function abortIfNotPostgreSql(): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.'
        );
    }
}
