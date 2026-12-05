<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\CredentialRequired;

/**
 * Refusal of a management request sent without the API key of the link.
 */
final class ApiKeyRequired extends CredentialRequired
{
    public function __construct()
    {
        parent::__construct('Bearer', 'missing', 'api_key');
    }
}
