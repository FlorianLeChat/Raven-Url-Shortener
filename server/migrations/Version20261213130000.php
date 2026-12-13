<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Creates the table of the settings of the instance (see InstanceSettings): a single row, written the first time the
 *  administrator opens or closes a feature or the instance issues its setup token (see InstanceSetupService). Until
 *  then, every feature stays open.
 *
 * @author Claude
 */
final class Version20261213130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the settings of the instance';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql(<<<'SQL'
            CREATE TABLE instance_settings (
                id SMALLINT NOT NULL,
                link_creation BOOLEAN DEFAULT true NOT NULL,
                webhooks BOOLEAN DEFAULT true NOT NULL,
                mqtt BOOLEAN DEFAULT true NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                setup_token VARCHAR(64) DEFAULT NULL,
                setup_token_expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
    }

    /**
     * Drops the table, which opens every feature again.
     *
     * @author Claude
     */
    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('DROP TABLE instance_settings');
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
