<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\Message;
use App\Domain\Shared\Violation;
use App\Domain\Link\Enum\ThreatType;
use App\Domain\Shared\ValidationFailed;

/**
 * Refusal of a target URL suspected by Google Safe Browsing. Its message names the threat, only voices a
 *  suspicion and names Google, as the terms of the service ask; the website adds the credit linked to the advisory.
 *
 * @see https://developers.google.com/safe-browsing/v4/usage-limits
 *
 * @author Claude
 */
final class UnsafeUrl extends ValidationFailed
{
    public function __construct(string $url, ThreatType $threat)
    {
        $message = new Message('unsafe_url.' . $threat->value, domain: 'link');

        parent::__construct(['url' => [new Violation('UNSAFE_URL_ERROR', $url, $message)]]);
    }
}
