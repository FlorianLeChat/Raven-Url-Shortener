<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use DateInterval;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Lifetime of the management keys of the links (see LinkApiKey).
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class ManagementKeySettings
{
    /**
     * Longest validity an administrator may set: five years.
     *
     * @author Claude
     */
    private const int MAX_VALIDITY_MONTHS = 60;

    /**
     * Longest grace period an administrator may set.
     *
     * @author Claude
     */
    private const int MAX_GRACE_DAYS = 365;

    /**
     * Months a key is valid from its creation or its last rotation. A key keeps the date it was given: a change applies
     *  to the next keys and rotations.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 3])]
    #[Assert\Range(min: 1, max: self::MAX_VALIDITY_MONTHS)]
    public int $validityMonths = 3;

    /**
     * Days an expired key can still be rotated by its owner, counted from its expiration date. A change applies to the
     *  keys that have expired already.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 30])]
    #[Assert\Range(min: 1, max: self::MAX_GRACE_DAYS)]
    public int $graceDays = 30;

    /**
     * Gives the time a new or rotated key is valid.
     *
     * @author Claude
     */
    public function getValidity(): DateInterval
    {
        $validity = new DateInterval('P0D');
        $validity->m = $this->validityMonths;

        return $validity;
    }

    /**
     * Gives the time an expired key can still be rotated by its owner.
     *
     * @author Claude
     */
    public function getGracePeriod(): DateInterval
    {
        $gracePeriod = new DateInterval('P0D');
        $gracePeriod->d = $this->graceDays;

        return $gracePeriod;
    }
}
