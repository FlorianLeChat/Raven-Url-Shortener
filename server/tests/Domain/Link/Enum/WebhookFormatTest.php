<?php

declare(strict_types=1);

namespace App\Tests\Domain\Link\Enum;

use PHPUnit\Framework\TestCase;
use App\Domain\Link\Enum\WebhookFormat;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests of the addresses each WebhookFormat accepts.
 *
 * @author Claude
 */
final class WebhookFormatTest extends TestCase
{
    /**
     * Addresses with whether the format accepts them.
     *
     * @return array<string, array{WebhookFormat, string, bool}>
     *
     * @author Claude
     */
    public static function getUrls(): array
    {
        $key = str_repeat('a1', 13);
        $workflow = '/powerautomate/automations/direct/workflows/abc/triggers/manual/paths/invoke?sig=x';

        return [
            'generic' => [WebhookFormat::Generic, 'https://example.com', true],
            'discord' => [WebhookFormat::Discord, 'https://discord.com/api/webhooks/123/aB-c_d?thread_id=4', true],
            'discord canary' => [WebhookFormat::Discord, 'https://Canary.discord.com/api/v10/webhooks/123/abc', true],
            'discord lookalike' => [WebhookFormat::Discord, 'https://notdiscord.com/api/webhooks/123/abc', false],
            'discord user info' => [WebhookFormat::Discord, 'https://discord.com@example.com/api/webhooks/1/a', false],
            'discord for slack' => [WebhookFormat::Discord, 'https://discord.com/api/webhooks/123/abc/slack', false],
            'slack' => [WebhookFormat::Slack, 'https://hooks.slack.com/services/T0/B0/xyz', true],
            'slack subdomain' => [WebhookFormat::Slack, 'https://hooks.slack.com.example.com/services/T0/B0/x', false],
            'teams' => [WebhookFormat::Teams, 'https://a.b.environment.api.powerplatform.com:443' . $workflow, true],
            'teams logic app' => [WebhookFormat::Teams, 'https://prod-1.westeurope.logic.azure.com/workflows/a', true],
            'teams retired connector' => [WebhookFormat::Teams, 'https://a.webhook.office.com/webhookb2/a', false],
            'mattermost' => [WebhookFormat::Mattermost, 'https://chat.example.com/hooks/' . $key, true],
            'mattermost in a folder' => [WebhookFormat::Mattermost, 'https://example.com/chat/hooks/' . $key, true],
            'mattermost short key' => [WebhookFormat::Mattermost, 'https://chat.example.com/hooks/abc', false],
            'ntfy' => [WebhookFormat::Ntfy, 'https://ntfy.sh/my_topic-1?auth=abc', true],
            'ntfy without topic' => [WebhookFormat::Ntfy, 'https://ntfy.sh/', false]
        ];
    }

    #[DataProvider('getUrls')]
    public function testAccepts(WebhookFormat $format, string $url, bool $isAccepted): void
    {
        self::assertSame($isAccepted, $format->accepts($url));
    }
}
