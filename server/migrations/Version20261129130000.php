<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the webhooks and the MQTT brokers of the links, each one belonging to the API key of its link,
 *  which holds the reference. The existing links have neither.
 */
final class Version20261129130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the webhooks and the MQTT brokers of the links';
    }

    /**
     * Creates the `link_webhook` and `link_mqtt_broker` tables, and the columns of the API keys referencing them:
     *  one webhook and one broker at most per key.
     */
    public function up(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE link_webhook (
                id UUID NOT NULL,
                url VARCHAR(2048) NOT NULL,
                events JSON NOT NULL,
                secret VARCHAR(64) NOT NULL,
                failures INT DEFAULT 0 NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('ALTER TABLE link_api_key ADD webhook_id UUID DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B474B7685C9BA60B ON link_api_key (webhook_id)');
        $this->addSql(
            'ALTER TABLE link_api_key ADD CONSTRAINT FK_B474B7685C9BA60B'
            . ' FOREIGN KEY (webhook_id) REFERENCES link_webhook (id) NOT DEFERRABLE'
        );

        $this->addSql(<<<'SQL'
            CREATE TABLE link_mqtt_broker (
                id UUID NOT NULL,
                url VARCHAR(2048) NOT NULL,
                topic VARCHAR(255) NOT NULL,
                username VARCHAR(255) DEFAULT NULL,
                password VARCHAR(255) DEFAULT NULL,
                events JSON NOT NULL,
                failures INT DEFAULT 0 NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL,
                PRIMARY KEY (id)
            )
            SQL);
        $this->addSql('ALTER TABLE link_api_key ADD mqtt_broker_id UUID DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B474B768269F15D9 ON link_api_key (mqtt_broker_id)');
        $this->addSql(
            'ALTER TABLE link_api_key ADD CONSTRAINT FK_B474B768269F15D9'
            . ' FOREIGN KEY (mqtt_broker_id) REFERENCES link_mqtt_broker (id) NOT DEFERRABLE'
        );
    }

    /**
     * Drops the tables and the columns: the links lose their webhooks and their brokers.
     */
    public function down(Schema $schema): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform,
            'Migration can only be executed safely on PostgreSQL.'
        );

        $this->addSql('ALTER TABLE link_api_key DROP CONSTRAINT FK_B474B7685C9BA60B');
        $this->addSql('DROP INDEX UNIQ_B474B7685C9BA60B');
        $this->addSql('ALTER TABLE link_api_key DROP webhook_id');
        $this->addSql('DROP TABLE link_webhook');
        $this->addSql('ALTER TABLE link_api_key DROP CONSTRAINT FK_B474B768269F15D9');
        $this->addSql('DROP INDEX UNIQ_B474B768269F15D9');
        $this->addSql('ALTER TABLE link_api_key DROP mqtt_broker_id');
        $this->addSql('DROP TABLE link_mqtt_broker');
    }
}
