<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Security;

use PHPUnit\Framework\TestCase;
use App\Infrastructure\Security\RateLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use App\Domain\Instance\Entity\InstanceSettings;

/**
 * Tests of RateLimit, with a different value for each setting.
 *
 * @author Claude
 */
final class RateLimitTest extends TestCase
{
    /**
     * @return array<string, array{RateLimit, int, string}>
     *
     * @author Claude
     */
    public static function provideRateLimits(): array
    {
        return [
            'reads' => [RateLimit::ReadApi, 11, '1 minute'],
            'writes' => [RateLimit::WriteApi, 12, '1 minute'],
            'webhook' => [RateLimit::LinkWebhook, 13, '1 minute'],
            'links of a client' => [RateLimit::LinkCreation, 14, '1 day'],
            'links of a block' => [RateLimit::LinkCreationBlock, 15, '1 day'],
            'links of an assistant' => [RateLimit::AssistantLink, 25, '1 day'],
            'links to a site' => [RateLimit::SiteLink, 16, '1 day'],
            'links of a client to a site' => [RateLimit::ClientSiteLink, 17, '1 day'],
            'URL checks' => [RateLimit::UrlCheck, 18, '1 day'],
            'URL checks of a block' => [RateLimit::UrlCheckBlock, 19, '1 day'],
            'destination checks' => [RateLimit::DestinationCheck, 18, '1 day'],
            'destination checks of a block' => [RateLimit::DestinationCheckBlock, 19, '1 day'],
            'reports of a client' => [RateLimit::ClientReport, 20, '1 day'],
            'checks with Google' => [RateLimit::ThreatCheck, 21, '1 day'],
            'reports of a link' => [RateLimit::LinkReport, 1, '45 days'],
            'passwords of a client' => [RateLimit::PasswordCheck, 22, '1 minute'],
            'wrong passwords of a client' => [RateLimit::ClientPassword, 23, '15 minutes'],
            'wrong passwords of a link' => [RateLimit::LinkPassword, 24, '15 minutes']
        ];
    }

    #[DataProvider('provideRateLimits')]
    public function testLimit(RateLimit $rateLimit, int $limit, string $interval): void
    {
        $settings = new InstanceSettings();
        $settings->rateLimits->readApi = 11;
        $settings->rateLimits->writeApi = 12;
        $settings->rateLimits->webhook = 13;
        $settings->links->quotas->perClient = 14;
        $settings->links->quotas->perBlock = 15;
        $settings->links->quotas->perSite = 16;
        $settings->links->quotas->perClientSite = 17;
        $settings->links->quotas->checksPerClient = 18;
        $settings->links->quotas->checksPerBlock = 19;
        $settings->links->reports->perClientDaily = 20;
        $settings->links->reports->clientDays = 45;
        $settings->links->safeBrowsing->checksPerClient = 21;
        $settings->rateLimits->passwordChecks = 22;
        $settings->rateLimits->passwordFailures = 23;
        $settings->rateLimits->linkPasswordFailures = 24;
        $settings->website->mcp->dailyLinks = 25;

        self::assertSame($limit, $rateLimit->limitIn($settings));
        self::assertSame($interval, $rateLimit->getInterval($settings));
        self::assertSame(
            $rateLimit === RateLimit::LinkReport ? 'fixed_window' : 'sliding_window',
            $rateLimit->getPolicy()
        );
    }

    public function testPasswordLimits(): void
    {
        $passwordLimits = array_filter(
            RateLimit::cases(),
            static fn (RateLimit $rateLimit): bool => $rateLimit->isPassword()
        );

        self::assertSame(
            [RateLimit::PasswordCheck, RateLimit::ClientPassword, RateLimit::LinkPassword],
            array_values($passwordLimits)
        );
    }
}
