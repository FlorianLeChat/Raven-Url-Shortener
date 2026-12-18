<?php

declare(strict_types=1);

namespace App\Domain\Link\Enum;

/**
 * Event sent to the webhooks and the MQTT broker when something happens to a link (see LinkEventNotifier).
 * The operator receives every event of every link, unless the settings of its webhook or broker narrow them
 *  (see OperatorWebhookSettings and OperatorMqttSettings).
 *  A link creator picks among the events of their own link, except `link.reported`: warning the author
 *  of an abusive link of a report would let them move it before the review, and `link.trust_requested`, which only
 *  tells the operator what the owner asked. `link.ping` is only sent to a destination of a link creator, to verify
 *  or test it. `link.api_key_expiring` and `link.api_key_expired` warn the owner before their API key is lost; they
 *  never carry the key.
 */
enum LinkEvent: string
{
    case Visited = 'link.visited';
    case MaxVisitsReached = 'link.max_visits_reached';
    case Updated = 'link.updated';
    case Deleted = 'link.deleted';
    case Expiring = 'link.expiring';
    case Expired = 'link.expired';
    case ApiKeyExpiring = 'link.api_key_expiring';
    case ApiKeyExpired = 'link.api_key_expired';
    case Trusted = 'link.trusted';
    case Reported = 'link.reported';
    case ReportReviewed = 'link.report_reviewed';
    case TrustRequested = 'link.trust_requested';
    case Ping = 'link.ping';

    /**
     * Values of every event, which the destinations of the administrator may be narrowed to.
     *
     * @return string[]
     *
     * @author Claude
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Events a link creator can subscribe the webhook of their link to.
     *
     * @return self[]
     */
    public static function ownerEvents(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $event): bool => !in_array($event, [self::Reported, self::TrustRequested, self::Ping], true)
        ));
    }

    /**
     * Turns the events into their values, every event a creator can pick when none is given.
     *
     * @param self[] $events
     * @return string[]
     */
    public static function toValues(array $events): array
    {
        $events = $events === [] ? self::ownerEvents() : $events;

        return array_values(array_unique(array_map(static fn (self $event): string => $event->value, $events)));
    }

    /**
     * Last segment of the MQTT topic of the event: `visited` for `link.visited`.
     */
    public function topicName(): string
    {
        return substr($this->value, strlen('link.'));
    }
}
