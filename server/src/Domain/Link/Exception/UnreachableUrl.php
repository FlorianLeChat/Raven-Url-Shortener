<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Message;
use App\Domain\Shared\Violation;
use App\Domain\Shared\ValidationFailed;

/**
 * Refusal of a target URL that cannot be reached or does not answer with a 200 status.
 */
final class UnreachableUrl extends ValidationFailed
{
    public function __construct(string $url)
    {
        parent::__construct([
            'url' => [new Violation('UNREACHABLE_URL_ERROR', $url, new Message('unreachable_url', domain: 'link'))]
        ]);
    }
}
