<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Lets one management key manage several links: the link now refers to its key, instead of the key to its link
 *  (see Link::$apiKey). Every existing key stays as it is, on the link it already manages. Adds the number of links a
 *  key may manage (see InstanceSettings::$maxLinksPerKey).
 *
 * @author Claude
 */
final class Version20261222120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Let one management key manage several links, up to a number set by the administrator';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE link ADD api_key_id UUID DEFAULT NULL');
        $this->addSql(
            'UPDATE link SET api_key_id = link_api_key.id FROM link_api_key'
            . ' WHERE link_api_key.link_id = link.id'
        );
        $this->addSql('CREATE INDEX IDX_36AC99F18BE312B3 ON link (api_key_id)');
        $this->addSql(
            'ALTER TABLE link ADD CONSTRAINT FK_36AC99F18BE312B3'
            . ' FOREIGN KEY (api_key_id) REFERENCES link_api_key (id) NOT DEFERRABLE'
        );

        $this->addSql('ALTER TABLE link_api_key DROP CONSTRAINT FK_B474B768ADA40271');
        $this->addSql('DROP INDEX UNIQ_B474B768ADA40271');
        $this->addSql('ALTER TABLE link_api_key DROP link_id');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B474B7688A90ABA9 ON link_api_key (key)');

        $this->addSql('ALTER TABLE instance_settings ADD max_links_per_key INT DEFAULT 100 NOT NULL');
    }

    /**
     * A key goes back to its single link. The former schema cannot hold a key that manages several links: the
     *  migration then stops before it changes anything, until each of these links has a key of its own.
     * @throws Exception
     *
     * @author Claude
     */
    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $sharedKeys = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM (SELECT api_key_id FROM link WHERE api_key_id IS NOT NULL'
            . ' GROUP BY api_key_id HAVING COUNT(*) > 1) shared_key'
        );

        $this->abortIf(
            $sharedKeys > 0,
            'Some management keys manage several links. Detach these links before you revert this migration.'
        );

        $this->addSql('ALTER TABLE instance_settings DROP max_links_per_key');

        $this->addSql('DROP INDEX UNIQ_B474B7688A90ABA9');
        $this->addSql('ALTER TABLE link_api_key ADD link_id UUID DEFAULT NULL');
        $this->addSql('UPDATE link_api_key SET link_id = link.id FROM link WHERE link.api_key_id = link_api_key.id');
        $this->addSql('ALTER TABLE link_api_key ALTER link_id SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_B474B768ADA40271 ON link_api_key (link_id)');
        $this->addSql(
            'ALTER TABLE link_api_key ADD CONSTRAINT FK_B474B768ADA40271'
            . ' FOREIGN KEY (link_id) REFERENCES link (id) NOT DEFERRABLE'
        );

        $this->addSql('ALTER TABLE link DROP CONSTRAINT FK_36AC99F18BE312B3');
        $this->addSql('DROP INDEX IDX_36AC99F18BE312B3');
        $this->addSql('ALTER TABLE link DROP api_key_id');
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
