<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use App\Domain\Shared\Message;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\TrustedDomains;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Instance\ValueObject\LinkSettingsUpdate;

/**
 * Rules every link of the instance is held to: how many of them a client may create, whether it may expire and how far
 *  ahead, the ports its MQTT broker may listen on, how many links may share its management key and how long that key
 *  lives, how its slug is made, the domains it is trusted on, the checks of its target URL, what its reports do, what
 *  its statistics keep and how long it stays without a visit. Each group is a group of the request too, which sends the
 *  other fields on their own (see LinkSettingsUpdate).
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class LinkSettings
{
    /**
     * Ports a broker of a link may listen on while `mqttTlsPortsOnly` is on: 8883 of MQTT over TLS, and 443 of HTTPS,
     *  which some hosted brokers also open to MQTT over TLS.
     *
     * @author Claude
     */
    public const array BROKER_TLS_PORTS = [443, 8883];

    /**
     * Highest number of links per management key an administrator may set.
     *
     * @author Claude
     */
    public const int MAX_LINKS_PER_KEY = 10_000;

    /**
     * Shortest delay an administrator may set for the latest expiration date, in days.
     *
     * @author Claude
     */
    public const int MIN_EXPIRATION_DAYS = 7;

    /**
     * Furthest expiration date anyone may set, in days from now: about ten years.
     *
     * @author Claude
     */
    public const int MAX_EXPIRATION_DAYS = 3_650;

    /**
     * Shortest random slug an administrator may set: shorter ones are too easy to guess.
     *
     * @author Claude
     */
    public const int MIN_RANDOM_SLUG_LENGTH = 6;

    /**
     * Longest slug a link can store.
     *
     * @author Claude
     */
    public const int MAX_SLUG_LENGTH = 50;

    /**
     * Highest number of reserved words an administrator may set.
     *
     * @author Claude
     */
    public const int MAX_RESERVED_SLUGS = 500;

    /**
     * Highest number of trusted domains an administrator may set.
     *
     * @author Claude
     */
    public const int MAX_TRUSTED_DOMAINS = 500;

    /**
     * Domain name with its extension, without a scheme, a port or a path.
     *
     * @author Claude
     */
    public const string DOMAIN_PATTERN = '/^([a-z\d]([a-z\d-]{0,61}[a-z\d])?\.)+[a-z][a-z\d-]{0,61}[a-z\d]$/Di';

    /**
     * Words reserved on a new instance: those of a sign-in page, and the brands and public services phishing imitates
     *  the most.
     *
     * @author Claude
     */
    public const array DEFAULT_RESERVED_SLUGS = [
        '2fa', 'account', 'admin', 'administrator', 'airbnb', 'aliexpress', 'amazon', 'ameli', 'amende',
        'amendes', 'americanexpress', 'antai', 'ants', 'apple', 'auth', 'authentication', 'bank', 'banque',
        'banquepopulaire', 'barclays', 'binance', 'bnp', 'bnpparibas', 'boursobank', 'boursorama', 'caf',
        'caissedepargne', 'chronopost', 'cic', 'coinbase', 'colissimo', 'compte', 'connexion', 'cpam', 'cpf',
        'creditagricole', 'creditmutuel', 'critair', 'dhl', 'discord', 'doctolib', 'docusign', 'dpd',
        'dropbox', 'ebay', 'edf', 'engie', 'facebook', 'fedex', 'franceconnect', 'francetravail',
        'gendarmerie', 'gmail', 'google', 'gouv', 'helpdesk', 'hsbc', 'icloud', 'impot', 'impots', 'instagram',
        'labanquepostale', 'laposte', 'lcl', 'leboncoin', 'ledger', 'linkedin', 'login', 'logon', 'mastercard',
        'metamask', 'microsoft', 'mondialrelay', 'motdepasse', 'n26', 'netflix', 'office365', 'onedrive',
        'otp', 'outlook', 'paiement', 'password', 'payment', 'paypal', 'revolut', 'royalmail', 'santander',
        'secure', 'security', 'sfr', 'sharepoint', 'signin', 'signup', 'sncf', 'societegenerale', 'steam',
        'support', 'telegram', 'tiktok', 'trezor', 'urssaf', 'usps', 'verification', 'verify', 'vinted',
        'wallet', 'webmail', 'wellsfargo', 'whatsapp'
    ];

    /**
     * Whether the creators may give their links an expiration date. Off, the dates already set still apply.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $expiration = true;

    /**
     * Furthest expiration date a creator may set, in days from now. The administrator only follows MAX_EXPIRATION_DAYS.
     *  Lowering it changes no date already set.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 365])]
    public int $expirationDays = 365;

    /**
     * Whether the brokers of the links must listen on one of BROKER_TLS_PORTS. The API resolves the host of a broker
     *  again each time it connects, so on any other port a DNS answer changed in between could make it probe a
     *  service of the private network. Turning it off accepts that risk to reach brokers on other ports.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $mqttTlsPortsOnly = true;

    /**
     * Links one management key may manage at most: the cap bounds what a leaked or expired key costs. Lowering it takes
     *  no link off a key already above it, which only accepts no more.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 100])]
    public int $maxLinksPerKey = 100;

    /**
     * Letters and digits of the slug drawn for a link that gets none (see SlugGenerator). The links keep the slug they
     *  have.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 8])]
    public int $randomSlugLength = 8;

    /**
     * Words the custom slugs cannot hold, in lowercase: a whole slug, a part between two dashes, parts put together, words
     *  glued together or, for most of the long ones, any piece of the slug, look-alike characters included (see
     *  ReservedWords). A random slug ignores them.
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON)]
    public array $reservedSlugs = self::DEFAULT_RESERVED_SLUGS;

    /**
     * Domains whose links skip the warning page, their subdomains included, in lowercase and without `www.` (see
     *  TrustedDomains). A link keeps the trust it got when its address was set: the list applies to the next one.
     *
     * @var string[]
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::JSON)]
    public array $trustedDomains = TrustedDomains::DEFAULT_DOMAINS;

    #[ORM\Embedded(class: LinkQuotaSettings::class)]
    public LinkQuotaSettings $quotas;

    #[ORM\Embedded(class: TargetCheckSettings::class)]
    public TargetCheckSettings $targetCheck;

    #[ORM\Embedded(class: CustomSlugSettings::class)]
    public CustomSlugSettings $customSlugs;

    #[ORM\Embedded(class: ManagementKeySettings::class)]
    public ManagementKeySettings $managementKeys;

    #[ORM\Embedded(class: ReportSettings::class)]
    public ReportSettings $reports;

    #[ORM\Embedded(class: StatisticsSettings::class)]
    public StatisticsSettings $statistics;

    #[ORM\Embedded(class: UnvisitedLinkSettings::class)]
    public UnvisitedLinkSettings $unvisitedLinks;

    #[ORM\Embedded(class: SafeBrowsingSettings::class)]
    public SafeBrowsingSettings $safeBrowsing;

    /**
     * Starts every group at its defaults. Doctrine fills the groups of a stored row without calling it.
     *
     * @author Claude
     */
    public function __construct()
    {
        $this->quotas = new LinkQuotaSettings();
        $this->targetCheck = new TargetCheckSettings();
        $this->customSlugs = new CustomSlugSettings();
        $this->managementKeys = new ManagementKeySettings();
        $this->reports = new ReportSettings();
        $this->statistics = new StatisticsSettings();
        $this->unvisitedLinks = new UnvisitedLinkSettings();
        $this->safeBrowsing = new SafeBrowsingSettings();
    }

    /**
     * Applies the Safe Browsing check of a request, its key merged with the stored one.
     * @throws ValidationFailed When the check is on without a key.
     *
     * @author Claude
     */
    private function applySafeBrowsing(SafeBrowsingSettings $safeBrowsing): void
    {
        $safeBrowsing->apiKey = InstanceSettings::mergeSecret($safeBrowsing->apiKey, $this->safeBrowsing->apiKey);

        if ($safeBrowsing->enabled && $safeBrowsing->apiKey === null) {
            $message = new Message('safe_browsing_key_required', domain: 'instance');

            throw ValidationFailed::single('safeBrowsing.apiKey', 'IS_BLANK_ERROR', null, $message);
        }

        $this->safeBrowsing = $safeBrowsing;
    }

    /**
     * Writes a list of words or domains in lowercase, each once, a domain without its `www.`.
     *
     * @param string[] $values
     * @return string[]
     *
     * @author Claude
     */
    private static function normalizeList(array $values): array
    {
        $normalize = static fn (string $value): string => preg_replace('/^www\./', '', strtolower($value)) ?? '';

        return array_values(array_unique(array_map($normalize, $values)));
    }

    /**
     * Applies the changes about the links (see InstanceSettings::apply()).
     * @throws ValidationFailed When the Safe Browsing check is on without a key.
     *
     * @author Claude
     */
    public function apply(LinkSettingsUpdate $update): void
    {
        $this->expiration = $update->expiration ?? $this->expiration;
        $this->expirationDays = $update->expirationDays ?? $this->expirationDays;
        $this->mqttTlsPortsOnly = $update->mqttTlsPortsOnly ?? $this->mqttTlsPortsOnly;
        $this->maxLinksPerKey = $update->maxLinksPerKey ?? $this->maxLinksPerKey;
        $this->randomSlugLength = $update->randomSlugLength ?? $this->randomSlugLength;
        $this->quotas = $update->linkQuotas ?? $this->quotas;
        $this->targetCheck = $update->targetCheck ?? $this->targetCheck;
        $this->customSlugs = $update->customSlugs ?? $this->customSlugs;
        $this->managementKeys = $update->managementKeys ?? $this->managementKeys;
        $this->reports = $update->reports ?? $this->reports;
        $this->statistics = $update->statistics ?? $this->statistics;
        $this->unvisitedLinks = $update->unvisitedLinks ?? $this->unvisitedLinks;

        if ($update->reservedSlugs !== null) {
            $this->reservedSlugs = self::normalizeList($update->reservedSlugs);
        }

        if ($update->trustedDomains !== null) {
            $this->trustedDomains = self::normalizeList($update->trustedDomains);
        }

        if ($update->safeBrowsing !== null) {
            $this->applySafeBrowsing($update->safeBrowsing);
        }
    }

    /**
     * Tells whether a broker of a link may listen on the port (see `mqttTlsPortsOnly`).
     *
     * @author Claude
     */
    public function allowsBrokerPort(int $port): bool
    {
        return !$this->mqttTlsPortsOnly || in_array($port, self::BROKER_TLS_PORTS, true);
    }
}
