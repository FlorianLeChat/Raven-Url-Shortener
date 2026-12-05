<?php

declare(strict_types=1);

namespace App\Domain\Link\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Link\Enum\LinkEvent;

/**
 * Events a destination of a link creator subscribed to (a webhook or an MQTT broker), and the failures in a row
 *  that disable it: it stops receiving events after `MAX_FAILURES` of them, until its owner updates it
 *  or a test succeeds.
 */
trait LinkEventSubscription
{
    /**
     * Failures in a row after which the destination is disabled.
     */
    public const int MAX_FAILURES = 5;

    /**
     * @var string[] Values of the subscribed events.
     */
    #[ORM\Column(type: Types::JSON)]
    public array $events = [];

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    public int $failures = 0;

    /**
     * Tells whether the destination still receives events: it has not failed `MAX_FAILURES` times in a row.
     */
    public function isEnabled(): bool
    {
        return $this->failures < self::MAX_FAILURES;
    }

    /**
     * Tells whether the destination receives the event: it is enabled and subscribed to it.
     */
    public function receives(LinkEvent $event): bool
    {
        return $this->isEnabled() && in_array($event->value, $this->events, true);
    }
}
