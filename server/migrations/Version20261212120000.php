<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds to the API keys of the links the address their owner is reminded at before the key expires, stored encrypted
 *  (see EncryptedStringType), with its language, the hash of its confirmation token and its dates. The request date
 *  is indexed for the cleanup of the unconfirmed addresses, and the token for the confirmation, which the keys set
 *  to one address together share.
 *
 * @author Claude
 */
final class Version20261212120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the reminder email of the link API keys';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql(<<<'SQL'
            ALTER TABLE link_api_key
                ADD reminder_email VARCHAR(255) DEFAULT NULL,
                ADD reminder_locale VARCHAR(2) DEFAULT NULL,
                ADD reminder_token VARCHAR(64) DEFAULT NULL,
                ADD reminder_requested_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                ADD reminder_confirmed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL
            SQL);
        $this->addSql('CREATE INDEX link_api_key_reminder_token_idx ON link_api_key (reminder_token)');
        $this->addSql(
            'CREATE INDEX link_api_key_reminder_requested_at_idx ON link_api_key (reminder_requested_at)'
        );
    }

    /**
     * Drops the columns with the addresses they hold.
     *
     * @author Claude
     */
    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('DROP INDEX link_api_key_reminder_requested_at_idx');
        $this->addSql('DROP INDEX link_api_key_reminder_token_idx');
        $this->addSql(<<<'SQL'
            ALTER TABLE link_api_key
                DROP reminder_email,
                DROP reminder_locale,
                DROP reminder_token,
                DROP reminder_requested_at,
                DROP reminder_confirmed_at
            SQL);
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
