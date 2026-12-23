<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * Threat a target URL is suspected of, named as Google Safe Browsing does.
 *
 * @author Claude
 */
enum ThreatType: string
{
    case Malware = 'MALWARE';
    case SocialEngineering = 'SOCIAL_ENGINEERING';
    case UnwantedSoftware = 'UNWANTED_SOFTWARE';
    case PotentiallyHarmfulApplication = 'POTENTIALLY_HARMFUL_APPLICATION';
}
