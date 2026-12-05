<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use App\Domain\Shared\DomainException;

/**
 * Refusal of a request acting on an option the link does not have: its API key, its webhook or its MQTT broker.
 */
abstract class LinkOptionMissing extends DomainException
{
}
