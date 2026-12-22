<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the format of the webhooks, of the links and of the operator (see WebhookFormat), and the language of the
 *  messages sent to the services. The existing webhooks keep receiving the events of Raven in JSON.
 *
 * @author Claude
 */
final class Version20261222150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the format of the webhooks';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql("ALTER TABLE link_webhook ADD format VARCHAR(16) DEFAULT 'generic' NOT NULL");
        $this->addSql("ALTER TABLE link_webhook ADD locale VARCHAR(2) DEFAULT 'en' NOT NULL");
        $this->addSql(
            "ALTER TABLE instance_settings ADD operator_webhook_format VARCHAR(16) DEFAULT 'generic' NOT NULL"
        );
    }

    /**
     * Drops the columns. The webhooks of the services would then receive a JSON body they refuse, unsigned: they are
     *  deleted, and the one of the operator is turned off.
     *
     * @author Claude
     */
    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql(
            'UPDATE link_api_key SET webhook_id = NULL FROM link_webhook'
            . " WHERE link_webhook.id = link_api_key.webhook_id AND link_webhook.format <> 'generic'"
        );
        $this->addSql("DELETE FROM link_webhook WHERE format <> 'generic'");
        $this->addSql(
            "UPDATE instance_settings SET operator_webhook_enabled = false WHERE operator_webhook_format <> 'generic'"
        );
        $this->addSql('ALTER TABLE instance_settings DROP operator_webhook_format');
        $this->addSql('ALTER TABLE link_webhook DROP locale');
        $this->addSql('ALTER TABLE link_webhook DROP format');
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
