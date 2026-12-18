<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Requests a client may send each minute, in production only, and events a destination of a link may receive each
 *  minute, always: that limit protects an endpoint that may belong to someone else than the link creator.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class RateLimitSettings
{
    /**
     * Highest number of requests or events a minute an administrator may set.
     *
     * @author Claude
     */
    public const int MAX_LIMIT = 100_000;

    /**
     * Whether the read and write requests of each client are limited.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    public bool $enabled = false;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 60])]
    #[Assert\Range(min: 1, max: self::MAX_LIMIT)]
    public int $readApi = 60;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 30])]
    #[Assert\Range(min: 1, max: self::MAX_LIMIT)]
    public int $writeApi = 30;

    /**
     * Events a minute sent to each webhook or MQTT broker of a link, 0 for no limit.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 60])]
    #[Assert\Range(min: 0, max: self::MAX_LIMIT)]
    public int $webhook = 60;
}
