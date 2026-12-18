<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Instance\Entity\RateLimitSettings;

/**
 * Limits the administrator sets from the settings of the instance, each read by a SettingsRateLimiterFactory.
 *
 * @author Claude
 */
enum RateLimit: string
{
    case ReadApi = 'read_api';
    case WriteApi = 'write_api';
    case LinkWebhook = 'link_webhook';

    /**
     * Gives the limit a minute of this kind among the settings.
     *
     * @author Claude
     */
    public function limitIn(RateLimitSettings $settings): int
    {
        return match ($this) {
            self::ReadApi => $settings->readApi,
            self::WriteApi => $settings->writeApi,
            self::LinkWebhook => $settings->webhook
        };
    }
}
