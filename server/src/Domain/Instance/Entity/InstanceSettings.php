<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Features the administrator opens or closes for the whole instance, at runtime: the creation of links, and the
 *  webhooks and MQTT brokers of the links. A single row holds them; an instance that never saved it runs with every
 *  feature open. Closing a feature keeps the existing destinations, which receive no event until it opens again.
 *  The administrator API key goes through every closed feature (see InstanceSettingsService).
 * The row also keeps the setup token of an instance without administrator key, issued by the console, as its
 *  SHA-256 hash until it expires or is used (see InstanceSetupService).
 *
 * @author Claude
 */
#[ORM\Entity]
class InstanceSettings
{
    /**
     * Identifier of the single row.
     *
     * @author Claude
     */
    public const int ID = 1;

    #[ORM\Id]
    #[ORM\Column(type: Types::SMALLINT)]
    public private(set) int $id = self::ID;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $linkCreation = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $webhooks = true;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $mqtt = true;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::STRING, length: 64, nullable: true)]
    public ?string $setupToken = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    public ?DateTimeImmutable $setupTokenExpiresAt = null;
}
