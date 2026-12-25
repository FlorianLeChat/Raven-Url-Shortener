<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\RateLimited;

/**
 * Refusal of a link to a site that has received its new links of the day, from the client or from all of them.
 *
 * @author Claude
 */
final class TooManyLinksToSite extends RateLimited
{
    /**
     * @param int $retryAfter Seconds until the next link is allowed, 1 at least.
     * @param int $maximum New links allowed a day.
     * @param string $translationKey Key of the message in the `link` domain, which tells whose links were counted.
     *
     * @author Claude
     */
    private function __construct(int $retryAfter, int $maximum, string $translationKey)
    {
        parent::__construct($retryAfter, $translationKey, ['%max%' => $maximum], 'link');
    }

    /**
     * Refuses a site that has received its links of all the clients.
     *
     * @author Claude
     */
    public static function fromEveryone(int $retryAfter, int $maximum): self
    {
        return new self($retryAfter, $maximum, 'too_many_links_to_site');
    }

    /**
     * Refuses a client that has created its links to the site.
     *
     * @author Claude
     */
    public static function fromClient(int $retryAfter, int $maximum): self
    {
        return new self($retryAfter, $maximum, 'too_many_client_links_to_site');
    }
}
