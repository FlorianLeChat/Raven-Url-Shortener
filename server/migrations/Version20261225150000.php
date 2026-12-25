<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Adds the rules of the links to the settings (see LinkSettings): the reserved words, the quotas, the check of the
 *  target URL, the trusted domains, the slugs, the expiration, the management keys, the reports, the statistics,
 *  the deletion of the unvisited links, the Google Safe Browsing checks of a client, the limits of the link
 *  passwords and the trust requests.
 *  The reserved words start at the list of a new instance. Every other rule starts at the value the API held in its
 *  code until then, except the pending reports of a trusted link: 10 at most, down from 20. The JSON columns keep no
 *  default: Doctrine always writes them.
 * The facts of the legal documents (see LegalSettings) start empty: the website held those of its author, which are
 *  wrong for any other instance.
 * The hashes of the slugs the links gave up (see RetiredSlug) start empty too: the slugs given up before are unknown
 *  and stay free. The CAPTCHA and the rate limits are on by default; an instance whose settings are already saved keeps
 *  its own.
 * The index of the visit counts on their link alone goes: the unique index of the groups starts with the same column
 *  (see VisitCountIndexListener).
 *
 * @author Claude
 */
final class Version20261225150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the rules of the links, the legal facts and the retired slugs, turn the CAPTCHA and the limits on, '
            . 'drop the redundant index of the visit counts';
    }

    public function up(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('DROP INDEX IDX_F06CBF03ADA40271');

        $this->addSql(
            'ALTER TABLE instance_settings ADD reserved_slugs JSON DEFAULT \'['
            . '"2fa","account","admin","administrator","airbnb","aliexpress","amazon","ameli",'
            . '"amende","amendes","americanexpress","antai","ants","apple","auth","authentication",'
            . '"bank","banque","banquepopulaire","barclays","binance","bnp","bnpparibas","boursobank",'
            . '"boursorama","caf","caissedepargne","chronopost","cic","coinbase","colissimo","compte",'
            . '"connexion","cpam","cpf","creditagricole","creditmutuel","critair","dhl","discord",'
            . '"doctolib","docusign","dpd","dropbox","ebay","edf","engie","facebook","fedex",'
            . '"franceconnect","francetravail","gendarmerie","gmail","google","gouv","helpdesk","hsbc",'
            . '"icloud","impot","impots","instagram","labanquepostale","laposte","lcl","leboncoin",'
            . '"ledger","linkedin","login","logon","mastercard","metamask","microsoft","mondialrelay",'
            . '"motdepasse","n26","netflix","office365","onedrive","otp","outlook","paiement",'
            . '"password","payment","paypal","revolut","royalmail","santander","secure","security",'
            . '"sfr","sharepoint","signin","signup","sncf","societegenerale","steam","support",'
            . '"telegram","tiktok","trezor","urssaf","usps","verification","verify","vinted","wallet",'
            . '"webmail","wellsfargo","whatsapp"'
            . ']\' NOT NULL'
        );
        $this->addSql('ALTER TABLE instance_settings ALTER reserved_slugs DROP DEFAULT');
        $this->addSql('ALTER TABLE instance_settings ALTER captcha_enabled SET DEFAULT true');
        $this->addSql('ALTER TABLE instance_settings ALTER rate_limits_enabled SET DEFAULT true');
        $this->addSql(
            'CREATE TABLE retired_slug (
                slug_hash VARCHAR(64) NOT NULL,
                retired_at TIMESTAMP(0) WITH TIME ZONE NOT NULL,
                PRIMARY KEY (slug_hash)
            )'
        );

        $this->addSql('ALTER TABLE instance_settings ADD quotas_per_client INT DEFAULT 10 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD quotas_per_block INT DEFAULT 100 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD quotas_per_site INT DEFAULT 10 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD quotas_per_client_site INT DEFAULT 5 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD quotas_checks_per_client INT DEFAULT 30 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD quotas_checks_per_block INT DEFAULT 300 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD quotas_batch_size INT DEFAULT 10 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD target_check_enabled BOOLEAN DEFAULT true NOT NULL');
        $this->addSql(
            'ALTER TABLE instance_settings ADD target_check_accepted_statuses JSON DEFAULT \'["200-299"]\' NOT NULL'
        );
        $this->addSql('ALTER TABLE instance_settings ADD target_check_max_redirects SMALLINT DEFAULT 1 NOT NULL');
        $this->addSql(
            'ALTER TABLE instance_settings ADD trusted_domains JSON DEFAULT \'['
            . '"dailymotion.com","youtube.com","ecosia.org","x.com","facebook.com","twitter.com",'
            . '"twitch.tv","vimeo.com","spotify.com","tiktok.com","soundcloud.com","instagram.com",'
            . '"whatsapp.com","apple.com","amazon.com","netflix.com","paypal.com","reddit.com",'
            . '"stackoverflow.com","wikipedia.org","bing.com","yahoo.com","pinterest.com","ebay.com",'
            . '"airbnb.com","uber.com","lyft.com","mozilla.org","amd.com","bbc.com","cnn.com",'
            . '"openai.com","quora.com","coursera.org","edx.org","udemy.com","kickstarter.com",'
            . '"deezer.com","fiverr.com","freelancer.com","telegram.org","protonmail.com",'
            . '"ycombinator.com","producthunt.com","hackernews.com","imdb.com","rottentomatoes.com",'
            . '"crunchbase.com","indeed.com","glassdoor.com"'
            . ']\' NOT NULL'
        );
        $this->addSql('ALTER TABLE instance_settings ALTER trusted_domains DROP DEFAULT');
        $this->addSql('ALTER TABLE instance_settings ALTER target_check_accepted_statuses DROP DEFAULT');

        $this->addSql('ALTER TABLE instance_settings ADD custom_slugs_min_length SMALLINT DEFAULT 1 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD custom_slugs_max_length SMALLINT DEFAULT 50 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD custom_slugs_reuse BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD random_slug_length SMALLINT DEFAULT 8 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD expiration BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD expiration_days SMALLINT DEFAULT 365 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD management_keys_validity_months SMALLINT DEFAULT 3 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD management_keys_grace_days SMALLINT DEFAULT 30 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD reports_client_days SMALLINT DEFAULT 30 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_per_client_daily SMALLINT DEFAULT 10 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_locking_reports SMALLINT DEFAULT 3 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_trusted_max SMALLINT DEFAULT 10 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_lock_on_threat BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_freeze_links BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_email_days SMALLINT DEFAULT 30 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD reports_retention_days SMALLINT DEFAULT 365 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD statistics_retention_days SMALLINT DEFAULT 365 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD statistics_referrer_hosts SMALLINT DEFAULT 100 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD unvisited_links_enabled BOOLEAN DEFAULT true NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD unvisited_links_days SMALLINT DEFAULT 365 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD safe_browsing_checks_per_client INT DEFAULT 200 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD rate_limits_password_checks INT DEFAULT 20 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD rate_limits_password_failures INT DEFAULT 10 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD rate_limits_link_password_failures INT DEFAULT 100 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD trust_requests_delay_days SMALLINT DEFAULT 30 NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD trust_requests_retention_days SMALLINT DEFAULT 365 NOT NULL');

        $this->addSql('ALTER TABLE instance_settings ADD legal_publisher VARCHAR(200) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD legal_contact VARCHAR(254) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD legal_host VARCHAR(500) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD legal_country VARCHAR(2) DEFAULT \'\' NOT NULL');
        $this->addSql('ALTER TABLE instance_settings ADD legal_jurisdiction VARCHAR(100) DEFAULT \'\' NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->abortIfNotPostgreSql();

        $this->addSql('ALTER TABLE instance_settings DROP quotas_per_client');
        $this->addSql('ALTER TABLE instance_settings DROP quotas_per_block');
        $this->addSql('ALTER TABLE instance_settings DROP quotas_per_site');
        $this->addSql('ALTER TABLE instance_settings DROP quotas_per_client_site');
        $this->addSql('ALTER TABLE instance_settings DROP quotas_checks_per_client');
        $this->addSql('ALTER TABLE instance_settings DROP quotas_checks_per_block');
        $this->addSql('ALTER TABLE instance_settings DROP quotas_batch_size');

        $this->addSql('ALTER TABLE instance_settings DROP target_check_enabled');
        $this->addSql('ALTER TABLE instance_settings DROP target_check_accepted_statuses');
        $this->addSql('ALTER TABLE instance_settings DROP target_check_max_redirects');
        $this->addSql('ALTER TABLE instance_settings DROP trusted_domains');

        $this->addSql('ALTER TABLE instance_settings DROP custom_slugs_min_length');
        $this->addSql('ALTER TABLE instance_settings DROP custom_slugs_max_length');
        $this->addSql('ALTER TABLE instance_settings DROP custom_slugs_reuse');
        $this->addSql('ALTER TABLE instance_settings DROP random_slug_length');

        $this->addSql('ALTER TABLE instance_settings DROP expiration');
        $this->addSql('ALTER TABLE instance_settings DROP expiration_days');

        $this->addSql('ALTER TABLE instance_settings DROP management_keys_validity_months');
        $this->addSql('ALTER TABLE instance_settings DROP management_keys_grace_days');

        $this->addSql('ALTER TABLE instance_settings DROP reports_client_days');
        $this->addSql('ALTER TABLE instance_settings DROP reports_per_client_daily');
        $this->addSql('ALTER TABLE instance_settings DROP reports_locking_reports');
        $this->addSql('ALTER TABLE instance_settings DROP reports_trusted_max');
        $this->addSql('ALTER TABLE instance_settings DROP reports_lock_on_threat');
        $this->addSql('ALTER TABLE instance_settings DROP reports_freeze_links');
        $this->addSql('ALTER TABLE instance_settings DROP reports_email_days');
        $this->addSql('ALTER TABLE instance_settings DROP reports_retention_days');

        $this->addSql('ALTER TABLE instance_settings DROP statistics_retention_days');
        $this->addSql('ALTER TABLE instance_settings DROP statistics_referrer_hosts');

        $this->addSql('ALTER TABLE instance_settings DROP unvisited_links_enabled');
        $this->addSql('ALTER TABLE instance_settings DROP unvisited_links_days');

        $this->addSql('ALTER TABLE instance_settings DROP safe_browsing_checks_per_client');

        $this->addSql('ALTER TABLE instance_settings DROP rate_limits_password_checks');
        $this->addSql('ALTER TABLE instance_settings DROP rate_limits_password_failures');
        $this->addSql('ALTER TABLE instance_settings DROP rate_limits_link_password_failures');

        $this->addSql('ALTER TABLE instance_settings DROP trust_requests_delay_days');
        $this->addSql('ALTER TABLE instance_settings DROP trust_requests_retention_days');

        $this->addSql('ALTER TABLE instance_settings DROP legal_publisher');
        $this->addSql('ALTER TABLE instance_settings DROP legal_contact');
        $this->addSql('ALTER TABLE instance_settings DROP legal_host');
        $this->addSql('ALTER TABLE instance_settings DROP legal_country');
        $this->addSql('ALTER TABLE instance_settings DROP legal_jurisdiction');

        $this->addSql('DROP TABLE retired_slug');
        $this->addSql('ALTER TABLE instance_settings ALTER captcha_enabled SET DEFAULT false');
        $this->addSql('ALTER TABLE instance_settings ALTER rate_limits_enabled SET DEFAULT false');
        $this->addSql('ALTER TABLE instance_settings DROP reserved_slugs');

        $this->addSql('CREATE INDEX IDX_F06CBF03ADA40271 ON visit_count (link_id)');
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
