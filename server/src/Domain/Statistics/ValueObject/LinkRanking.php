<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

/**
 * Links of a management key by their visits over a period, the most visited first.
 *
 * @author Claude
 */
final readonly class LinkRanking
{
    /**
     * @param list<TopLink> $links
     *
     * @author Claude
     */
    public function __construct(
        public Period $period,
        public array $links
    ) {
    }
}
