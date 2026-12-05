<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\InvalidCredential;

/**
 * Refusal of a management request sent with a malformed or wrong API key.
 */
final class InvalidApiKey extends InvalidCredential
{
    public function __construct()
    {
        parent::__construct('invalid', translationDomain: 'api_key');
    }
}
