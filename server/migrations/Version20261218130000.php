<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the choice of implicit TLS for the mail server (see SmtpSettings::$implicitTls). A mail server set on port 465
 *  already used implicit TLS, so it starts with the option on; the others keep STARTTLS.
 *
 * @author Claude
 */
final class Version20261218130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let the administrator choose implicit TLS for the mail server';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings ADD smtp_implicit_tls BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE instance_settings SET smtp_implicit_tls = true WHERE smtp_port = 465');
    }

    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings DROP smtp_implicit_tls');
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
