<?php

declare(strict_types=1);

namespace App\Domain\Instance\ValueObject;

use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\Instance\Entity\InstanceSettings;

/**
 * Outcome of the setup of the instance: its settings as they are now, and the first administrator API key, holding
 *  its clear value, never disclosed again.
 *
 * @author Claude
 */
final readonly class InstanceSetup
{
    public function __construct(
        public InstanceSettings $settings,
        public AccessKey $adminKey
    ) {
    }
}
