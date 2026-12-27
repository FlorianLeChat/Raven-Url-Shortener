<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Messaging;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use Symfony\Component\Uid\Uuid;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Enum\WebhookFormat;
use App\Infrastructure\ShortLinkAddress;
use App\Infrastructure\Messaging\WebhookTarget;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Infrastructure\Messaging\WebhookPayload;
use App\Infrastructure\Messaging\LinkEventMessage;
use App\Infrastructure\Messaging\WebhookNoticeWriter;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Messaging\WebhookPayloadFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Translation\TranslatorBagInterface;

/**
 * Tests of WebhookPayloadFactory: the body each service receives, with values written to break out of it, and the
 *  details of every event in both languages.
 *
 * @author Claude
 */
final class WebhookPayloadFactoryTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Reason of a report trying to end the code around it, to mention everyone and to hide a link.
     *
     * @author Claude
     */
    private const string HOSTILE_REASON = "` @everyone <!channel>\n[click](https://evil.example.com) & more";

    private const string SHORT_URL = 'https://raven.example.org/shortener/redirect/my%20link';

    protected function setUp(): void
    {
        parent::setUp();

        self::loadFixtures((string) self::bootKernel()->getProjectDir());
    }

    /**
     * Describes an event of a link, two visits out of ten.
     *
     * @param array<string, mixed> $data
     *
     * @author Claude
     */
    private static function createMessage(LinkEvent $event, array $data = []): LinkEventMessage
    {
        $link = [
            'url' => 'https://example.com/?a=1&b=2',
            'slug' => 'my link',
            'options' => ['visits' => 2, 'maxVisits' => 10]
        ];

        return new LinkEventMessage(
            Uuid::v7(),
            'test',
            '1.4.0',
            $event,
            new DateTimeImmutable('2026-12-22T10:15:00+01:00'),
            Uuid::v7(),
            $link,
            $data
        );
    }

    /**
     * Builds the request of an event in a format.
     *
     * @author Claude
     */
    private static function createPayload(
        WebhookFormat $format,
        LinkEventMessage $message,
        ?string $locale = 'en'
    ): WebhookPayload {
        /** @var TranslatorInterface $translator */
        $translator = self::getContainer()->get(TranslatorInterface::class);

        /** @var InstanceSettingsRepository $settings */
        $settings = self::getContainer()->get(InstanceSettingsRepository::class);
        $factory = new WebhookPayloadFactory(new WebhookNoticeWriter($translator, new ShortLinkAddress($settings)));

        return $factory->create(new WebhookTarget('https://example.com', '', null, 0, $format, $locale), $message);
    }

    /**
     * Builds the decoded JSON body of a report in a format.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function createReport(WebhookFormat $format): array
    {
        $message = self::createMessage(LinkEvent::Reported, ['report' => Uuid::v7(), 'reason' => self::HOSTILE_REASON]);

        return json_decode(self::createPayload($format, $message)->body, true, flags: JSON_THROW_ON_ERROR);
    }

    public function testDiscord(): void
    {
        $body = self::createReport(WebhookFormat::Discord);
        $embed = $body['embeds'][0];

        self::assertSame(['parse' => []], $body['allowed_mentions']);
        self::assertSame('Short link reported', $embed['title']);
        self::assertSame(self::SHORT_URL, $embed['url']);
        self::assertSame('2026-12-22T10:15:00+01:00', $embed['timestamp']);
        self::assertSame('Raven Url Shortener 1.4.0 (test)', $embed['footer']['text']);
        self::assertSame([
            ['name' => 'Short link', 'value' => '`' . self::SHORT_URL . '`'],
            ['name' => 'Target address', 'value' => '`https://example.com/?a=1&b=2`'],
            ['name' => 'Visits', 'value' => '`2 / 10`'],
            [
                'name' => 'Reason',
                'value' => "`' @everyone <!channel> [click](https://evil.example.com) & more`"
            ]
        ], $embed['fields']);
    }

    public function testSlack(): void
    {
        $body = self::createReport(WebhookFormat::Slack);

        self::assertSame('Short link reported', $body['text']);
        self::assertSame('*<' . self::SHORT_URL . '|Short link reported>*', $body['blocks'][0]['text']['text']);
        self::assertSame(
            "*Reason*\n`' @everyone &lt;!channel&gt; [click](https://evil.example.com) &amp; more`",
            $body['blocks'][4]['text']['text']
        );
    }

    public function testTeams(): void
    {
        $body = self::createReport(WebhookFormat::Teams);
        $card = $body['attachments'][0]['content'];

        self::assertSame('message', $body['type']);
        self::assertNull($body['attachments'][0]['contentUrl']);
        self::assertSame('AdaptiveCard', $card['type']);
        self::assertSame(self::SHORT_URL, $card['selectAction']['url']);
        self::assertSame('RichTextBlock', $card['body'][4]['type']);
        self::assertStringContainsString('[click](https://evil.example.com)', $card['body'][4]['inlines'][1]['text']);
    }

    public function testMattermost(): void
    {
        $attachment = self::createReport(WebhookFormat::Mattermost)['attachments'][0];

        self::assertSame(self::SHORT_URL, $attachment['title_link']);
        self::assertSame('#1447E6', $attachment['color']);
        self::assertSame(
            "`' @everyone <!channel> [click](https://evil.example.com) & more`",
            $attachment['fields'][3]['value']
        );
    }

    public function testNtfy(): void
    {
        $message = self::createMessage(LinkEvent::TrustRequested, ['reason' => str_repeat("\u{1F600}", 2000)]);
        $payload = self::createPayload(WebhookFormat::Ntfy, $message, 'fr');

        self::assertSame(self::SHORT_URL, $payload->headers['X-Click']);
        self::assertSame(
            'Confiance demandée pour un lien court',
            base64_decode(substr($payload->headers['X-Title'], 10, -2), true)
        );
        self::assertStringStartsWith('Lien court: ' . self::SHORT_URL . "\n", $payload->body);
        self::assertStringEndsWith('Raven Url Shortener 1.4.0 (test)', $payload->body);
        self::assertLessThanOrEqual(4096, strlen($payload->body));
        self::assertTrue(mb_check_encoding($payload->body, 'UTF-8'));
    }

    public function testWithoutWebsiteAddress(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->frontendUrl = '';
        });

        $message = self::createMessage(LinkEvent::Visited);
        $discord = self::createPayload(WebhookFormat::Discord, $message)->body;
        $teams = self::createPayload(WebhookFormat::Teams, $message)->body;
        $slack = self::createPayload(WebhookFormat::Slack, $message)->body;

        self::assertStringContainsString('"value":"`my link`"', $discord);
        self::assertStringNotContainsString('"url":', $discord);
        self::assertStringNotContainsString('selectAction', $teams);
        self::assertStringContainsString('"*Short link visited*"', $slack);
        self::assertArrayNotHasKey('X-Click', self::createPayload(WebhookFormat::Ntfy, $message)->headers);
    }

    public function testDetails(): void
    {
        $fields = [
            'id', 'url', 'slug', 'enabled', 'trusted', 'options.password', 'options.expiresAt', 'options.maxVisits',
            'options.maxVisitsAction', 'options.apiManagement', 'options.apiKey', 'options.reminder', 'options.webhook',
            'options.mqtt'
        ];
        $expected = [
            'Changes: target address, visit limit' => [LinkEvent::Updated, ['fields' => ['url', 'options.maxVisits']]],
            'Reason: Deleted by its owner' => [LinkEvent::Deleted, ['reason' => 'owner']],
            'Effect on the link: It expires' => [LinkEvent::MaxVisitsReached, ['action' => 'expire']],
            'Decision: Report rejected, link kept' => [LinkEvent::ReportReviewed, ['status' => 'rejected']],
            'Links of the key: one, two' => [LinkEvent::ApiKeyExpiring, ['slugs' => ['one', 'two']]],
            '(UTC+01:00)' => [LinkEvent::ApiKeyExpired, ['rotationDeadline' => '2026-12-25T09:00:00+01:00']],
            'Expiration: soon' => [LinkEvent::ApiKeyExpiring, ['expiresAt' => 'soon']]
        ];

        foreach ($expected as $line => [$event, $data]) {
            $payload = self::createPayload(WebhookFormat::Ntfy, self::createMessage($event, $data), null);

            self::assertStringContainsString($line, $payload->body);
        }

        /** @var TranslatorInterface&TranslatorBagInterface $translator */
        $translator = self::getContainer()->get(TranslatorInterface::class);
        $keys = [
            ...array_map(static fn (string $event): string => 'event.' . $event, LinkEvent::values()),
            ...array_map(static fn (string $field): string => 'changed.' . $field, $fields)
        ];

        foreach (['en', 'fr'] as $locale) {
            foreach ($keys as $key) {
                self::assertTrue($translator->getCatalogue($locale)->defines($key, 'webhook'), $key);
            }
        }
    }
}
