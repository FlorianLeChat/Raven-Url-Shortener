<?php

declare(strict_types=1);

namespace App\Domain\Instance\ValueObject;

use App\Domain\Instance\Entity\LinkSettings;
use App\Domain\Instance\Entity\ReportSettings;
use App\Domain\Instance\Entity\LinkQuotaSettings;
use App\Domain\Instance\Entity\StatisticsSettings;
use App\Domain\Instance\Entity\CustomSlugSettings;
use App\Domain\Instance\Entity\TargetCheckSettings;
use App\Domain\Instance\Entity\SafeBrowsingSettings;
use App\Domain\Instance\Entity\ManagementKeySettings;
use App\Domain\Instance\Entity\UnvisitedLinkSettings;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Changes the administrator asks for about the rules of the links (see LinkSettings), a part of the settings request
 *  (see InstanceSettingsUpdate).
 *
 * @author Claude
 */
abstract class LinkSettingsUpdate
{
    public ?bool $expiration = null;

    #[Assert\Range(min: LinkSettings::MIN_EXPIRATION_DAYS, max: LinkSettings::MAX_EXPIRATION_DAYS)]
    public ?int $expirationDays = null;

    public ?bool $mqttTlsPortsOnly = null;

    #[Assert\Range(min: 1, max: LinkSettings::MAX_LINKS_PER_KEY)]
    public ?int $maxLinksPerKey = null;

    #[Assert\Range(min: LinkSettings::MIN_RANDOM_SLUG_LENGTH, max: LinkSettings::MAX_SLUG_LENGTH)]
    public ?int $randomSlugLength = null;

    /**
     * @var string[]|null
     */
    #[Assert\Count(max: LinkSettings::MAX_RESERVED_SLUGS)]
    #[Assert\All([
        new Assert\Sequentially([
            new Assert\NotBlank(),
            new Assert\Type('string'),
            new Assert\Length(max: 50),
            new Assert\Regex(pattern: '/^[a-z0-9]+$/Di')
        ])
    ])]
    public ?array $reservedSlugs = null;

    /**
     * @var string[]|null
     */
    #[Assert\Count(max: LinkSettings::MAX_TRUSTED_DOMAINS)]
    #[Assert\All([
        new Assert\Sequentially([
            new Assert\NotBlank(),
            new Assert\Type('string'),
            new Assert\Length(max: 253),
            new Assert\Regex(pattern: LinkSettings::DOMAIN_PATTERN)
        ])
    ])]
    public ?array $trustedDomains = null;

    #[Assert\Valid]
    public ?LinkQuotaSettings $linkQuotas = null;

    #[Assert\Valid]
    public ?TargetCheckSettings $targetCheck = null;

    #[Assert\Valid]
    public ?CustomSlugSettings $customSlugs = null;

    #[Assert\Valid]
    public ?ManagementKeySettings $managementKeys = null;

    #[Assert\Valid]
    public ?ReportSettings $reports = null;

    #[Assert\Valid]
    public ?StatisticsSettings $statistics = null;

    #[Assert\Valid]
    public ?UnvisitedLinkSettings $unvisitedLinks = null;

    #[Assert\Valid]
    public ?SafeBrowsingSettings $safeBrowsing = null;
}
