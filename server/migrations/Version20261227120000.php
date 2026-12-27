<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the settings of the MCP server (see McpSettings). An existing instance opens the tools of the links to the AI
 *  assistants, keeps those of the administrator closed and still asks the CAPTCHA.
 *  The read-only mode is off, and the existing access keys (see AccessKey) keep every tool.
 * Adds who vouched for a trusted link too (see LinkTrust). The links already trusted name no one, since nothing
 *  recorded it.
 * Adds whether an administrator disabled a link (see LinkModeration::$disabledByAdmin). A link disabled after an
 *  accepted report is one of them; nothing recorded who disabled the others, which their owner can still enable.
 * Adds the target URL a trust request was made for (see TrustRequest). An existing request takes the current one of its
 *  link.
 * Drops the index on the last visit of the links: the cleanup reads that date or the creation one, which this index
 *  cannot serve, while each visit updated it.
 * Raises the default quota of a client from 10 to 30 too, since each change of a link counts in it, with the limits
 *  that would stop a client before it: the checks, the links to one site and the read requests. An instance that kept
 *  a former default gets the new one.
 * Replaces the choice of implicit TLS for the mail server with three (see SmtpTls). An existing mail server keeps its
 *  behaviour: implicit TLS, or STARTTLS only when it offers it.
 *
 * @author Claude
 */
final class Version20261227120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the settings of the MCP server, the tools of the access keys, the source of the trust of a link, '
            . 'the links disabled by an administrator, the address of the trust requests, the new limits of the '
            . 'clients and the encryption of the mail server, drop the index on the last visit of the links';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings ADD mcp_enabled BOOLEAN DEFAULT true NOT NULL');
        $this->addSql(
            'ALTER TABLE instance_settings ADD mcp_tools JSON DEFAULT \'['
            . '"create_link","check_slug","report_link","get_link","list_links",'
            . '"get_link_statistics","update_link","set_link_state","rotate_key",'
            . '"delete_link","create_links","inspect_link","get_qr_code","get_management_key",'
            . '"compare_statistics","attach_link","detach_link","regenerate_slug","regenerate_id",'
            . '"request_trust","test_webhook","test_mqtt"'
            . ']\' NOT NULL'
        );
        $this->addSql('ALTER TABLE instance_settings ALTER mcp_tools DROP DEFAULT');
        $this->addSql('ALTER TABLE instance_settings ADD mcp_captcha_free BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD mcp_daily_links INT DEFAULT 3 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD mcp_read_only BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE access_key ADD assistant_tools JSON DEFAULT \'[]\' NOT NULL');
        $this->addSql('ALTER TABLE access_key ALTER assistant_tools DROP DEFAULT');
        $this->addSql('ALTER TABLE link ADD trusted_by VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE link ADD disabled_by_admin BOOLEAN DEFAULT false NOT NULL');
        $this->addSql(
            'UPDATE link SET disabled_by_admin = true WHERE enabled = false AND EXISTS '
            . '(SELECT 1 FROM report WHERE report.link_id = link.id AND report.status = \'accepted\')'
        );
        $this->addSql('ALTER TABLE trust_request ADD requested_url VARCHAR(2048) DEFAULT NULL');
        $this->addSql(
            'UPDATE trust_request SET requested_url = (SELECT url FROM link WHERE link.id = trust_request.link_id)'
        );
        $this->addSql('ALTER TABLE trust_request ALTER requested_url SET NOT NULL');
        $this->addSql('DROP INDEX link_visited_at_idx');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_per_client SET DEFAULT 30');
        $this->addSql('UPDATE instance_settings SET quotas_per_client = 30 WHERE quotas_per_client = 10');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_per_site SET DEFAULT 20');
        $this->addSql('UPDATE instance_settings SET quotas_per_site = 20 WHERE quotas_per_site = 10');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_per_client_site SET DEFAULT 10');
        $this->addSql('UPDATE instance_settings SET quotas_per_client_site = 10 WHERE quotas_per_client_site = 5');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_checks_per_client SET DEFAULT 60');
        $this->addSql('UPDATE instance_settings SET quotas_checks_per_client = 60 WHERE quotas_checks_per_client = 30');
        $this->addSql('ALTER TABLE instance_settings ALTER rate_limits_read_api SET DEFAULT 120');
        $this->addSql('UPDATE instance_settings SET rate_limits_read_api = 120 WHERE rate_limits_read_api = 60');
        $this->addSql('ALTER TABLE instance_settings ADD smtp_tls VARCHAR(10) DEFAULT \'explicit\' NOT NULL');
        $this->addSql(
            'UPDATE instance_settings SET smtp_tls = '
            . 'CASE WHEN smtp_implicit_tls THEN \'implicit\' ELSE \'optional\' END'
        );
        $this->addSql('ALTER TABLE instance_settings DROP smtp_implicit_tls');
    }

    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings DROP mcp_enabled');
        $this->addSql('ALTER TABLE instance_settings DROP mcp_tools');
        $this->addSql('ALTER TABLE instance_settings DROP mcp_captcha_free');
        $this->addSql('ALTER TABLE instance_settings DROP mcp_daily_links');
        $this->addSql('ALTER TABLE instance_settings DROP mcp_read_only');
        $this->addSql('ALTER TABLE access_key DROP assistant_tools');
        $this->addSql('CREATE INDEX link_visited_at_idx ON link (visited_at)');
        $this->addSql('ALTER TABLE trust_request DROP requested_url');
        $this->addSql('ALTER TABLE link DROP disabled_by_admin');
        $this->addSql('ALTER TABLE link DROP trusted_by');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_per_client SET DEFAULT 10');
        $this->addSql('UPDATE instance_settings SET quotas_per_client = 10 WHERE quotas_per_client = 30');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_per_site SET DEFAULT 10');
        $this->addSql('UPDATE instance_settings SET quotas_per_site = 10 WHERE quotas_per_site = 20');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_per_client_site SET DEFAULT 5');
        $this->addSql('UPDATE instance_settings SET quotas_per_client_site = 5 WHERE quotas_per_client_site = 10');
        $this->addSql('ALTER TABLE instance_settings ALTER quotas_checks_per_client SET DEFAULT 30');
        $this->addSql('UPDATE instance_settings SET quotas_checks_per_client = 30 WHERE quotas_checks_per_client = 60');
        $this->addSql('ALTER TABLE instance_settings ALTER rate_limits_read_api SET DEFAULT 60');
        $this->addSql('UPDATE instance_settings SET rate_limits_read_api = 60 WHERE rate_limits_read_api = 120');
        $this->addSql('ALTER TABLE instance_settings ADD smtp_implicit_tls BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('UPDATE instance_settings SET smtp_implicit_tls = true WHERE smtp_tls = \'implicit\'');
        $this->addSql('ALTER TABLE instance_settings DROP smtp_tls');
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
