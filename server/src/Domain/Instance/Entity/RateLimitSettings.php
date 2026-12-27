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
     * Highest number of passwords an administrator may let one client send: each costs a bcrypt computation.
     *
     * @author Claude
     */
    private const int MAX_PASSWORDS = 1_000;

    /**
     * Whether the read and write requests of each client are limited.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    public bool $enabled = true;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 120])]
    #[Assert\Range(min: 1, max: self::MAX_LIMIT)]
    public int $readApi = 120;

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

    /**
     * Link passwords checked in a minute for a client, right or wrong, over every link. Like the two limits below, it
     *  applies whether the requests are limited or not (see LinkPasswordGuard).
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 20])]
    #[Assert\Range(min: 1, max: self::MAX_PASSWORDS)]
    public int $passwordChecks = 20;

    /**
     * Wrong passwords a client sends to a link in 15 minutes before the link refuses it. Below the limit of the link,
     *  or a single client could lock the link for its other visitors.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 10])]
    #[Assert\Range(min: 1, max: self::MAX_PASSWORDS)]
    #[Assert\LessThan(propertyPath: 'linkPasswordFailures')]
    public int $passwordFailures = 10;

    /**
     * Wrong passwords a link receives in 15 minutes, from all the clients, before it refuses everyone.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 100])]
    #[Assert\Range(min: 2, max: self::MAX_LIMIT)]
    public int $linkPasswordFailures = 100;
}
