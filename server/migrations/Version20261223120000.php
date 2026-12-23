<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the settings of the Google Safe Browsing check, off until the administrator turns it on, the source of the
 *  reports (see ReportSource), the existing ones coming from visitors, and the URL the check suspected.
 *
 * @author Claude
 */
final class Version20261223120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the Google Safe Browsing check';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings ADD safe_browsing_enabled BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD safe_browsing_api_key TEXT DEFAULT NULL');
        $this->addSql(
            'ALTER TABLE instance_settings ADD safe_browsing_block_when_unavailable BOOLEAN DEFAULT true NOT NULL'
        );
        $this->addSql("ALTER TABLE report ADD source VARCHAR(20) DEFAULT 'visitor' NOT NULL");
        $this->addSql('ALTER TABLE report ADD suspected_url VARCHAR(2048) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE report DROP suspected_url');
        $this->addSql('ALTER TABLE report DROP source');
        $this->addSql('ALTER TABLE instance_settings DROP safe_browsing_block_when_unavailable');
        $this->addSql('ALTER TABLE instance_settings DROP safe_browsing_api_key');
        $this->addSql('ALTER TABLE instance_settings DROP safe_browsing_enabled');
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
