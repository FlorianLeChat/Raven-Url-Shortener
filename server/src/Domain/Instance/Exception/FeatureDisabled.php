<?php

declare(strict_types=1);

namespace App\Domain\Instance\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a request using a feature the administrator closed for the instance (see InstanceSettings).
 *
 * @author Claude
 */
abstract class FeatureDisabled extends DomainException
{
}
