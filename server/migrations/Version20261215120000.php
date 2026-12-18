<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the settings the administrator now sets from the setup page and the administration page instead of the
 *  environment of the server: the address of the website, the CAPTCHA, the private API, the rate limits, the mail
 *  server, the webhook and the MQTT broker of the operator and the analytics. The values of the old environment
 *  variables are not imported: each column takes the default of InstanceSettings, every feature among them off,
 *  until the administrator sets it again. The secrets are stored encrypted (see EncryptedStringType).
 *
 * @author Claude
 */
final class Version20261215120000 extends AbstractMigration
{
    /**
     * Columns added to `instance_settings`, with their PostgreSQL definition.
     *
     * @author Claude
     */
    private const array COLUMNS = [
        'frontend_url' => "VARCHAR(2048) DEFAULT '' NOT NULL",
        'captcha_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'captcha_hmac_key' => 'TEXT DEFAULT NULL',
        'private_api_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'private_api_allowed_origins' => "JSON DEFAULT '[]' NOT NULL",
        'private_api_key' => 'TEXT DEFAULT NULL',
        'rate_limits_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'rate_limits_read_api' => 'INT DEFAULT 60 NOT NULL',
        'rate_limits_write_api' => 'INT DEFAULT 30 NOT NULL',
        'rate_limits_webhook' => 'INT DEFAULT 60 NOT NULL',
        'smtp_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'smtp_host' => "VARCHAR(255) DEFAULT '' NOT NULL",
        'smtp_port' => 'INT DEFAULT 587 NOT NULL',
        'smtp_username' => "VARCHAR(255) DEFAULT '' NOT NULL",
        'smtp_password' => 'TEXT DEFAULT NULL',
        'operator_webhook_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'operator_webhook_url' => "VARCHAR(2048) DEFAULT '' NOT NULL",
        'operator_webhook_secret' => 'TEXT DEFAULT NULL',
        'operator_webhook_events' => "JSON DEFAULT '[]' NOT NULL",
        'operator_mqtt_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'operator_mqtt_host' => "VARCHAR(255) DEFAULT '' NOT NULL",
        'operator_mqtt_port' => 'INT DEFAULT 1883 NOT NULL',
        'operator_mqtt_username' => "VARCHAR(255) DEFAULT '' NOT NULL",
        'operator_mqtt_password' => 'TEXT DEFAULT NULL',
        'operator_mqtt_tls' => 'BOOLEAN DEFAULT false NOT NULL',
        'operator_mqtt_tls_ca_file' => "VARCHAR(255) DEFAULT '' NOT NULL",
        'operator_mqtt_topic_prefix' => "VARCHAR(100) DEFAULT 'raven' NOT NULL",
        'operator_mqtt_qos' => 'SMALLINT DEFAULT 1 NOT NULL',
        'operator_mqtt_retain' => 'BOOLEAN DEFAULT false NOT NULL',
        'operator_mqtt_events' => "JSON DEFAULT '[]' NOT NULL",
        'analytics_enabled' => 'BOOLEAN DEFAULT false NOT NULL',
        'analytics_endpoint' => "VARCHAR(2048) DEFAULT '' NOT NULL",
        'analytics_project_id' => "VARCHAR(100) DEFAULT '' NOT NULL",
        'analytics_environment' => "VARCHAR(50) DEFAULT '' NOT NULL",
        'analytics_respect_dnt' => 'BOOLEAN DEFAULT true NOT NULL'
    ];

    public function getDescription(): string
    {
        return 'Move the settings of the environment to the settings of the instance';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        foreach (self::COLUMNS as $column => $definition) {
            $this->addSql(sprintf('ALTER TABLE instance_settings ADD %s %s', $column, $definition));
        }
    }

    /**
     * Drops the columns, and the secrets they hold with them.
     *
     * @author Claude
     */
    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE instance_settings DROP %s', $column));
        }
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
