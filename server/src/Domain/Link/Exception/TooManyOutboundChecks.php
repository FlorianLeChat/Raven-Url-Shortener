<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a target URL, a webhook, an MQTT broker or an email address sent once the client has used the requests of
 *  the day the API makes to check them.
 *
 * @author Claude
 */
final class TooManyOutboundChecks extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next check is allowed, 1 at least.
     * @param string $translationKey Key of the message in the `link` domain, which names what was checked.
     *
     * @author Claude
     */
    private function __construct(int $retryAfter, string $translationKey)
    {
        parent::__construct($retryAfter, $translationKey, translationDomain: 'link');
    }

    /**
     * Refuses a target URL.
     *
     * @author Claude
     */
    public static function ofUrls(int $retryAfter): self
    {
        return new self($retryAfter, 'too_many_url_checks');
    }

    /**
     * Refuses a webhook or an MQTT broker.
     *
     * @author Claude
     */
    public static function ofDestinations(int $retryAfter): self
    {
        return new self($retryAfter, 'too_many_destination_checks');
    }

    /**
     * Refuses an email address.
     *
     * @author Claude
     */
    public static function ofEmails(int $retryAfter): self
    {
        return new self($retryAfter, 'too_many_email_checks');
    }
}
