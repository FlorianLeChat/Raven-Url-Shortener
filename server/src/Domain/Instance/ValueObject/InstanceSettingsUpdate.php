<?php

declare(strict_types=1);

namespace App\Domain\Instance\ValueObject;

use App\Domain\Instance\Entity\LinkSettings;
use App\Domain\Instance\Entity\SmtpSettings;
use App\Domain\Instance\Entity\CaptchaSettings;
use App\Domain\Instance\Entity\AnalyticsSettings;
use App\Domain\Instance\Entity\RateLimitSettings;
use App\Domain\Instance\Entity\PrivateApiSettings;
use App\Domain\Instance\Entity\OperatorMqttSettings;
use App\Domain\Instance\Entity\SafeBrowsingSettings;
use Symfony\Component\Validator\Constraints as Assert;
use App\Domain\Instance\Entity\OperatorWebhookSettings;

/**
 * Changes the administrator asks for, from the setup page or the administration page, with their constraints. A null
 *  value keeps the current setting. A group given replaces the whole group, except its secret: a null secret keeps the
 *  current one and an empty string removes it (see InstanceSettings::apply()).
 * Its fields are public and filled one by one, so the bodies of the setup and update requests extend it.
 *
 * @author Claude
 */
class InstanceSettingsUpdate
{
    public ?bool $linkCreation = null;

    public ?bool $webhooks = null;

    public ?bool $mqtt = null;

    public ?bool $mqttTlsPortsOnly = null;

    #[Assert\Range(min: 1, max: LinkSettings::MAX_LINKS_PER_KEY)]
    public ?int $maxLinksPerKey = null;

    #[Assert\Length(max: 2048)]
    #[Assert\Url(requireTld: false)]
    public ?string $frontendUrl = null;

    #[Assert\Valid]
    public ?CaptchaSettings $captcha = null;

    #[Assert\Valid]
    public ?SafeBrowsingSettings $safeBrowsing = null;

    #[Assert\Valid]
    public ?PrivateApiSettings $privateApi = null;

    #[Assert\Valid]
    public ?RateLimitSettings $rateLimits = null;

    #[Assert\Valid]
    public ?SmtpSettings $smtp = null;

    #[Assert\Valid]
    public ?OperatorWebhookSettings $operatorWebhook = null;

    #[Assert\Valid]
    public ?OperatorMqttSettings $operatorMqtt = null;

    #[Assert\Valid]
    public ?AnalyticsSettings $analytics = null;
}
