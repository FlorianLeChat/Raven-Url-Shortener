<?php

declare(strict_types=1);

namespace App\Infrastructure\Security;

use App\Domain\Instance\Entity\InstanceSettings;

/**
 * Limits the administrator sets from the settings of the instance, each read by a SettingsRateLimiterFactory. The value
 *  of a case names its limiter and its windows in the storage.
 *
 * @author Claude
 */
enum RateLimit: string
{
    case ReadApi = 'read_api';
    case WriteApi = 'write_api';
    case LinkWebhook = 'link_webhook';
    case LinkCreation = 'link_creation';
    case LinkCreationBlock = 'link_creation_block';
    case AssistantLink = 'assistant_link';
    case SiteLink = 'site_link';
    case ClientSiteLink = 'client_site_link';
    case UrlCheck = 'url_check';
    case UrlCheckBlock = 'url_check_block';
    case DestinationCheck = 'destination_check';
    case DestinationCheckBlock = 'destination_check_block';
    case ThreatCheck = 'threat_check';
    case LinkReport = 'link_report';
    case ClientReport = 'client_report';
    case PasswordCheck = 'link_password_check';
    case ClientPassword = 'link_password_client';
    case LinkPassword = 'link_password';

    /**
     * Gives the limit of this kind among the settings.
     *
     * @author Claude
     */
    public function limitIn(InstanceSettings $settings): int
    {
        $rateLimits = $settings->rateLimits;
        $quotas = $settings->links->quotas;

        return match ($this) {
            self::ReadApi => $rateLimits->readApi,
            self::WriteApi => $rateLimits->writeApi,
            self::LinkWebhook => $rateLimits->webhook,
            self::LinkCreation => $quotas->perClient,
            self::LinkCreationBlock => $quotas->perBlock,
            self::AssistantLink => $settings->website->mcp->dailyLinks,
            self::SiteLink => $quotas->perSite,
            self::ClientSiteLink => $quotas->perClientSite,
            self::UrlCheck, self::DestinationCheck => $quotas->checksPerClient,
            self::UrlCheckBlock, self::DestinationCheckBlock => $quotas->checksPerBlock,
            self::ThreatCheck => $settings->links->safeBrowsing->checksPerClient,
            self::LinkReport => 1,
            self::ClientReport => $settings->links->reports->perClientDaily,
            self::PasswordCheck => $rateLimits->passwordChecks,
            self::ClientPassword => $rateLimits->passwordFailures,
            self::LinkPassword => $rateLimits->linkPasswordFailures
        };
    }

    /**
     * Tells whether the limit is about the link passwords, whose windows have a storage of their own (see
     *  `config/packages/rate_limiter.php`).
     *
     * @author Claude
     */
    public function isPassword(): bool
    {
        return in_array($this, [self::PasswordCheck, self::ClientPassword, self::LinkPassword], true);
    }

    /**
     * Gives the way the limit counts: over the time just past, but from its first report for the one of a link.
     *
     * @author Claude
     */
    public function getPolicy(): string
    {
        return $this === self::LinkReport ? 'fixed_window' : 'sliding_window';
    }

    /**
     * Gives the time the limit covers.
     *
     * @author Claude
     */
    public function getInterval(InstanceSettings $settings): string
    {
        return match ($this) {
            self::ReadApi, self::WriteApi, self::LinkWebhook, self::PasswordCheck => '1 minute',
            self::ClientPassword, self::LinkPassword => '15 minutes',
            self::LinkReport => sprintf('%d days', $settings->links->reports->clientDays),
            default => '1 day'
        };
    }
}
