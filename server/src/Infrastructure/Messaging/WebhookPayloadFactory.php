<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use DateTimeInterface;
use App\Domain\Link\Enum\WebhookFormat;

/**
 * Builds the request of an event in the format of its webhook (see WebhookFormat): the JSON body of the event, signed
 *  by WebhookSender, or the message of a service, without any header of Raven.
 * The values of a message come from the creator of the link, or from the author of a report: each service shows them as
 *  code or as plain text, so they can neither format the message, hide a link nor mention someone. Only the title
 *  leads somewhere, to the short link.
 *
 * @author Claude
 */
final readonly class WebhookPayloadFactory
{
    /**
     * Colour of the messages, the blue of the website, as an integer for Discord and in hexadecimal for Mattermost.
     *
     * @author Claude
     */
    private const int COLOR = 0x1447E6;

    /**
     * Bytes ntfy accepts in a message: it turns a longer one into an attached file.
     *
     * @author Claude
     */
    private const int NTFY_MAX_LENGTH = 4096;

    /**
     * Name Discord asks of the programs calling its API: `DiscordBot (<address>, <version>)`.
     *
     * @author Claude
     */
    private const string DISCORD_USER_AGENT = 'DiscordBot (https://github.com/FlorianLeChat/Raven-Url-Shortener, %s)';

    public function __construct(
        private WebhookNoticeWriter $writer
    ) {
    }

    /**
     * Encodes a JSON body with its headers.
     *
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     *
     * @author Claude
     */
    private static function json(array $body, array $headers = []): WebhookPayload
    {
        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return new WebhookPayload($json, $headers + ['Content-Type' => 'application/json']);
    }

    /**
     * Shows a value as code in the Markdown of the services: a backtick would end it.
     *
     * @author Claude
     */
    private static function code(string $value): string
    {
        return '`' . str_replace('`', "'", $value) . '`';
    }

    /**
     * Escapes the three characters Slack reads as markup.
     *
     * @author Claude
     */
    private static function escapeSlack(string $value): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $value);
    }

    /**
     * Builds the embed of Discord, which may mention nobody.
     *
     * @author Claude
     */
    private static function createDiscord(WebhookNotice $notice, LinkEventMessage $message): WebhookPayload
    {
        $fields = [];

        foreach ($notice->fields as $label => $value) {
            $fields[] = ['name' => $label, 'value' => self::code($value)];
        }

        $embed = [
            'title' => $notice->title,
            'color' => self::COLOR,
            'fields' => $fields,
            'footer' => ['text' => $notice->footer],
            'timestamp' => $message->occurredAt->format(DateTimeInterface::ATOM)
        ];

        if ($notice->url !== '') {
            $embed['url'] = $notice->url;
        }

        return self::json(
            ['embeds' => [$embed], 'allowed_mentions' => ['parse' => []]],
            ['User-Agent' => sprintf(self::DISCORD_USER_AGENT, $message->version)]
        );
    }

    /**
     * Builds the blocks of Slack, one per field: a section holds 3000 characters. The text is what a notification
     *  shows.
     *
     * @author Claude
     */
    private static function createSlack(WebhookNotice $notice): WebhookPayload
    {
        $section = static fn (string $text): array
            => ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $text]];

        $title = $notice->url !== ''
            ? sprintf('<%s|%s>', self::escapeSlack($notice->url), self::escapeSlack($notice->title))
            : self::escapeSlack($notice->title);

        $blocks = [$section('*' . $title . '*')];

        foreach ($notice->fields as $label => $value) {
            $blocks[] = $section(sprintf("*%s*\n%s", self::escapeSlack($label), self::escapeSlack(self::code($value))));
        }

        $blocks[] = ['type' => 'context', 'elements' => [['type' => 'plain_text', 'text' => $notice->footer]]];

        return self::json(['text' => self::escapeSlack($notice->title), 'blocks' => $blocks]);
    }

    /**
     * Builds the Adaptive Card of Teams. The runs of a rich text block read no Markdown.
     *
     * @author Claude
     */
    private static function createTeams(WebhookNotice $notice): WebhookPayload
    {
        $card = [
            '$schema' => 'http://adaptivecards.io/schemas/adaptive-card.json',
            'type' => 'AdaptiveCard',
            'version' => '1.2',
            'body' => [[
                'type' => 'TextBlock',
                'text' => $notice->title,
                'size' => 'Medium',
                'weight' => 'Bolder',
                'wrap' => true
            ]]
        ];

        foreach ($notice->fields as $label => $value) {
            $card['body'][] = ['type' => 'RichTextBlock', 'inlines' => [
                ['type' => 'TextRun', 'text' => $label . ': ', 'weight' => 'Bolder'],
                ['type' => 'TextRun', 'text' => $value]
            ]];
        }

        $card['body'][] = ['type' => 'TextBlock', 'text' => $notice->footer, 'size' => 'Small', 'isSubtle' => true];

        if ($notice->url !== '') {
            $card['selectAction'] = ['type' => 'Action.OpenUrl', 'url' => $notice->url];
        }

        return self::json(['type' => 'message', 'attachments' => [[
            'contentType' => 'application/vnd.microsoft.card.adaptive',
            'contentUrl' => null,
            'content' => $card
        ]]]);
    }

    /**
     * Builds the attachment of Mattermost, which finds no mention in code.
     *
     * @author Claude
     */
    private static function createMattermost(WebhookNotice $notice): WebhookPayload
    {
        $fields = [];

        foreach ($notice->fields as $label => $value) {
            $fields[] = ['title' => $label, 'value' => self::code($value), 'short' => false];
        }

        return self::json(['attachments' => [[
            'fallback' => $notice->title,
            'color' => sprintf('#%06X', self::COLOR),
            'title' => $notice->title,
            'title_link' => $notice->url,
            'fields' => $fields,
            'footer' => $notice->footer
        ]]]);
    }

    /**
     * Builds the plain text of ntfy, with its title and the short link a tap opens in the headers, where only ASCII is
     *  safe. The challenge of a verification comes first: ntfy repeats the message in its answer.
     *
     * @author Claude
     */
    private static function createNtfy(WebhookNotice $notice, LinkEventMessage $message): WebhookPayload
    {
        $headers = [
            'Content-Type' => 'text/plain; charset=utf-8',
            'X-Title' => '=?UTF-8?B?' . base64_encode($notice->title) . '?='
        ];

        if ($notice->url !== '') {
            $headers['X-Click'] = $notice->url;
        }

        $challenge = $message->data['challenge'] ?? null;
        $text = is_string($challenge) ? $challenge . "\n" . $notice->toText() : $notice->toText();

        return new WebhookPayload(mb_strcut($text, 0, self::NTFY_MAX_LENGTH), $headers);
    }

    /**
     * Builds the request of the event for the webhook.
     *
     * @author Claude
     */
    public function create(WebhookTarget $target, LinkEventMessage $message): WebhookPayload
    {
        if ($target->format === WebhookFormat::Generic) {
            return new WebhookPayload($message->toJson(), ['Content-Type' => 'application/json']);
        }

        $notice = $this->writer->write($message, $target->locale);

        return match ($target->format) {
            WebhookFormat::Discord => self::createDiscord($notice, $message),
            WebhookFormat::Slack => self::createSlack($notice),
            WebhookFormat::Teams => self::createTeams($notice),
            WebhookFormat::Mattermost => self::createMattermost($notice),
            WebhookFormat::Ntfy => self::createNtfy($notice, $message)
        };
    }
}
