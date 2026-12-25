<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use DateTimeImmutable;
use DateTimeInterface;
use IntlDateFormatter;
use App\Domain\Link\Enum\LinkEvent;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Writes the text of an event for the services (see WebhookFormat), from the `webhook` translation domain: what
 *  happened, the short link and its target, its visits, and the details of the event. Like the event itself, nothing
 *  describes the visitor. A long value is cut, so a message always fits the limits of the services.
 *
 * @author Claude
 */
final readonly class WebhookNoticeWriter
{
    /**
     * Characters kept of a value: with every field at this length, the message stays under the limits of each service,
     *  the lowest being the 6000 characters of a Discord embed.
     *
     * @author Claude
     */
    private const int MAX_VALUE_LENGTH = 500;

    /**
     * Details of the events that are codes, each translated.
     *
     * @author Claude
     */
    private const array CODE_DETAILS = ['action', 'status'];

    /**
     * Details of the events that are dates.
     *
     * @author Claude
     */
    private const array DATE_DETAILS = ['expiresAt', 'rotationDeadline'];

    public function __construct(
        private TranslatorInterface $translator,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Address of the short link on the website, empty when the administrator has not set the address of the website.
     *
     * @author Claude
     */
    private function getShortUrl(string $slug): string
    {
        $siteUrl = rtrim($this->settings->get()->website->frontendUrl, '/');

        return $siteUrl === '' ? '' : $siteUrl . '/redirect/' . rawurlencode($slug);
    }

    /**
     * Puts a value on one line, without its control characters, and cuts it past `MAX_VALUE_LENGTH`.
     *
     * @author Claude
     */
    private static function clean(string $value): string
    {
        $line = trim((string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', $value));

        return mb_strimwidth($line, 0, self::MAX_VALUE_LENGTH, '...');
    }

    /**
     * Writes a date of an event with its time and its offset, in the language of the reader.
     *
     * @author Claude
     */
    private static function formatDate(string $value, string $locale): string
    {
        $date = DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value);

        if ($date === false) {
            return $value;
        }

        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::LONG,
            IntlDateFormatter::SHORT,
            $date->getTimezone()
        );

        return $formatter->format($date) . ' (UTC' . $date->format('P') . ')';
    }

    /**
     * Writes a detail of the event, null for one a reader has no use for: the identifier of a report or of a request,
     *  and the challenge of a verification.
     *
     * @param LinkEventMessage $message Event the detail belongs to: a `reason` is a code when a link is deleted, and
     *  the words of a visitor or an owner otherwise.
     * @author Claude
     */
    private function describeDetail(LinkEventMessage $message, string $name, mixed $value, string $locale): ?string
    {
        $translate = fn (string $group, string $code): string
            => $this->translator->trans($group . '.' . $code, [], 'webhook', $locale);

        if (is_array($value)) {
            $names = array_filter($value, is_string(...));

            return implode(', ', $name === 'fields'
                ? array_map(static fn (string $field): string => $translate('changed', $field), $names)
                : $names);
        }

        if (!is_string($value) || $name === 'challenge') {
            return null;
        }

        $isDeletionReason = $name === 'reason' && $message->event === LinkEvent::Deleted;

        return match (true) {
            $isDeletionReason, in_array($name, self::CODE_DETAILS, true) => $translate($name, $value),
            in_array($name, self::DATE_DETAILS, true) => self::formatDate($value, $locale),
            default => $value
        };
    }

    /**
     * Writes the event in a language, the default one of the API when the reader has none.
     *
     * @author Claude
     */
    public function write(LinkEventMessage $message, ?string $locale): WebhookNotice
    {
        $locale ??= $this->translator->getLocale();

        /** @var array{slug: string, url: string, options: array{visits: int, maxVisits: int|null}} $link */
        $link = $message->link;
        $shortUrl = $this->getShortUrl($link['slug']);
        $maxVisits = $link['options']['maxVisits'];
        $visits = (string) $link['options']['visits'];
        $details = [
            'link' => $shortUrl !== '' ? $shortUrl : $link['slug'],
            'target' => $link['url'],
            'visits' => $maxVisits === null ? $visits : $visits . ' / ' . $maxVisits
        ];

        foreach ($message->data as $name => $value) {
            $details[$name] = $this->describeDetail($message, $name, $value, $locale);
        }

        $fields = [];

        foreach ($details as $name => $detail) {
            if ($detail !== null) {
                $fields[$this->translator->trans('detail.' . $name, [], 'webhook', $locale)] = self::clean($detail);
            }
        }

        return new WebhookNotice(
            $this->translator->trans('event.' . $message->event->value, [], 'webhook', $locale),
            $shortUrl,
            $fields,
            sprintf('Raven Url Shortener %s (%s)', $message->version, $message->environment)
        );
    }
}
