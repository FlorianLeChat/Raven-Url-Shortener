<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

use App\Domain\Shared\InvalidCredential;

/**
 * Refusal of the setup of the instance with a setup token that is wrong, expired or was never issued.
 *
 * @author Claude
 */
final class InvalidSetupToken extends InvalidCredential
{
    public function __construct()
    {
        parent::__construct('invalid_setup_token', translationDomain: 'instance');
    }
}
