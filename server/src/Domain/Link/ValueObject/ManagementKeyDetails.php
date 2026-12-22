<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use DateTimeImmutable;

/**
 * What the holder of a management key learns of it before putting links on it: how many links it manages, how many it
 *  may manage, the slug of the latest one, by which they recognize the key, and its expiration date.
 *
 * @author Claude
 */
final readonly class ManagementKeyDetails
{
    /**
     * @param string|null $latestSlug Null when another request emptied the key meanwhile.
     *
     * @author Claude
     */
    public function __construct(
        public int $links,
        public int $maxLinks,
        public ?string $latestSlug,
        public DateTimeImmutable $expiresAt
    ) {
    }
}
