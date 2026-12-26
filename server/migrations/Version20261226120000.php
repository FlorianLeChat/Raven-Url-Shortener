<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the privacy settings (see PrivacySettings). An existing instance keeps its anonymized IP addresses and its masked
 *  logs, and declares neither a hosting in Europe nor the GDPR until its administrator does.
 *
 * @author Claude
 */
final class Version20261226120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the privacy settings of the instance';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings ADD privacy_hosted_in_europe BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD privacy_gdpr BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD privacy_full_ip_addresses BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD privacy_log_masking VARCHAR(10) DEFAULT \'full\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings DROP privacy_hosted_in_europe');
        $this->addSql('ALTER TABLE instance_settings DROP privacy_gdpr');
        $this->addSql('ALTER TABLE instance_settings DROP privacy_full_ip_addresses');
        $this->addSql('ALTER TABLE instance_settings DROP privacy_log_masking');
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
