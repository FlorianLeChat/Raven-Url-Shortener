<?php

declare(strict_types=1);

namespace App\Domain\AccessKey\Enum;

/**
 * Check an access key relaxes for the requests sending it (see AccessKeyListener).
 * `admin` makes the key an administrator API key: sent as `Authorization: Bearer <key>`, it opens the administrator
 *  endpoints and lifts every restriction (see AdminApiKeyListener). The setup of the instance issues the first one.
 */
enum AccessKeyCapability: string
{
    case Admin = 'admin';
    case PrivateApi = 'private_api';
    case RateLimitBypass = 'rate_limit_bypass';
    case CaptchaBypass = 'captcha_bypass';
    case TrustedLinks = 'trusted_links';
    case ReservedSlugs = 'reserved_slugs';
    case UnreachableUrls = 'unreachable_urls';

    /**
     * Values of every capability, as the `Choice` constraint of AccessKey lists them.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
