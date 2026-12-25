<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Links a client may create, links a site may receive and addresses the API may request for a client, each over 24
 *  hours. They hold whether the rate limits of the API are on or not (see RateLimitSettings), and the administrator
 *  is exempt from all of them. A block is an IPv6 /48 network, which a single subscriber may hold whole.
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class LinkQuotaSettings
{
    /**
     * Highest quota an administrator may set.
     *
     * @author Claude
     */
    public const int MAX_QUOTA = 100_000;

    /**
     * Highest number of addresses an administrator may let the website shorten at once: it sends one request for each.
     *
     * @author Claude
     */
    public const int MAX_BATCH_SIZE = 50;

    /**
     * Links a client creates, or gives another address or slug.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 10])]
    #[Assert\Range(min: 1, max: self::MAX_QUOTA)]
    public int $perClient = 10;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 100])]
    #[Assert\Range(min: 1, max: self::MAX_QUOTA)]
    public int $perBlock = 100;

    /**
     * New links one site receives from all the clients.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 10])]
    #[Assert\Range(min: 1, max: self::MAX_QUOTA)]
    public int $perSite = 10;

    /**
     * New links one site receives from the same client.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 5])]
    #[Assert\Range(min: 1, max: self::MAX_QUOTA)]
    public int $perClientSite = 5;

    /**
     * Target URLs the API requests for a client. The webhooks and the MQTT brokers it verifies have a count of their
     *  own, with the same quota.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 30])]
    #[Assert\Range(min: 1, max: self::MAX_QUOTA)]
    public int $checksPerClient = 30;

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 300])]
    #[Assert\Range(min: 1, max: self::MAX_QUOTA)]
    public int $checksPerBlock = 300;

    /**
     * Addresses the website shortens at once. Only the website reads it: the API creates one link a request.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 10])]
    #[Assert\Range(min: 1, max: self::MAX_BATCH_SIZE)]
    public int $batchSize = 10;
}
