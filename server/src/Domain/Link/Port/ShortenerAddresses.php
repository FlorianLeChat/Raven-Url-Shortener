<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

/**
 * Base addresses where the shortener itself answers: its website and its API. A link may not lead back to them.
 *
 * @author Claude
 */
interface ShortenerAddresses
{
    /**
     * @return list<string> Absolute base URLs, each with the path the service lives under, if any.
     */
    public function list(): array;
}
