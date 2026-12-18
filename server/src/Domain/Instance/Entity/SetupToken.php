<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Setup token of an instance without administrator key, issued by the console and kept as its SHA-256 hash until it
 *  expires or is used (see InstanceSetupService). Both are null while no token is pending.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class SetupToken
{
    #[ORM\Column(name: 'setup_token', type: Types::STRING, length: 64, nullable: true)]
    public ?string $hash = null;

    #[ORM\Column(name: 'setup_token_expires_at', type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $expiresAt = null;
}
