<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Instance\ValueObject\InstanceSettingsUpdate;

/**
 * Settings of the website, a part of the settings of the instance (see InstanceSettings): its address, its analytics,
 *  the facts of its legal documents and what it declares about the personal data, which also rules the logs. The request sends each of them on its own.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class WebsiteSettings
{
    /**
     * Address of the website, linked in the emails and listed among the addresses of the shortener, empty for none.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::STRING, length: 2048, options: ['default' => ''])]
    public string $frontendUrl = '';

    #[ORM\Embedded(class: AnalyticsSettings::class)]
    public AnalyticsSettings $analytics;

    #[ORM\Embedded(class: LegalSettings::class)]
    public LegalSettings $legal;

    #[ORM\Embedded(class: PrivacySettings::class)]
    public PrivacySettings $privacy;

    /**
     * Starts every group at its defaults. Doctrine fills the groups of a stored row without calling it.
     *
     * @author Claude
     */
    public function __construct()
    {
        $this->analytics = new AnalyticsSettings();
        $this->legal = new LegalSettings();
        $this->privacy = new PrivacySettings();
    }

    /**
     * Applies the changes about the website (see InstanceSettings::apply()).
     *
     * @author Claude
     */
    public function apply(InstanceSettingsUpdate $update): void
    {
        $this->frontendUrl = $update->frontendUrl ?? $this->frontendUrl;
        $this->analytics = $update->analytics ?? $this->analytics;
        $this->legal = $update->legal ?? $this->legal;
        $this->privacy = $update->privacy ?? $this->privacy;
    }
}
