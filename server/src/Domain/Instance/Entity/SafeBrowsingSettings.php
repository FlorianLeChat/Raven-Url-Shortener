<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;
use App\Infrastructure\Persistence\Type\EncryptedStringType;

/**
 * Check of the target URLs with Google Safe Browsing, before a link is saved then every day (see ThreatCheck). Google
 *  receives the whole target URLs, and allows the free API for a non-commercial use only.
 *
 * @see https://developers.google.com/safe-browsing/v4/lookup-api
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class SafeBrowsingSettings
{
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    /**
     * Google Cloud API key, required while the check is on. In a request body, null or a missing field keeps the
     *  current key and an empty string removes it.
     *
     * @author Claude
     */
    #[ORM\Column(type: EncryptedStringType::NAME, nullable: true)]
    #[Assert\Length(max: 255)]
    public ?string $apiKey = null;

    /**
     * Whether a target URL is refused while Google cannot check it: service unreachable, quota used up or key refused.
     *  Otherwise the link is saved, and the daily check catches up.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $blockWhenUnavailable = true;

    /**
     * Target URLs one client may have checked over 24 hours, so that it cannot use up the quota Google gives the
     *  instance (see ThreatCheckLimiter).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 200])]
    #[Assert\Range(min: 1, max: 100_000)]
    public int $checksPerClient = 200;
}
