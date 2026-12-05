<?php

declare(strict_types=1);

namespace App\Domain\Link\Port;

use App\Domain\Link\Exception\UnreachableUrl;

/**
 * Makes sure the target URL of a link answers before the link is saved.
 */
interface UrlChecker
{
    /**
     * @throws UnreachableUrl When the URL is unreachable or does not answer with a success.
     */
    public function check(string $url): void;
}
