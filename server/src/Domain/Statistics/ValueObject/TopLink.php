<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

use Symfony\Component\Uid\Uuid;

/**
 * One of the most visited links of the instance over a period, named by its identifier and its slug.
 *
 * @author Claude
 */
final readonly class TopLink
{
    public function __construct(
        public Uuid $id,
        public string $slug,
        public int $visits
    ) {
    }
}
