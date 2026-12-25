<?php

declare(strict_types=1);

namespace App\Domain\Instance\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the visit statistics keep (see VisitCount).
 *
 * @author Claude
 */
#[ORM\Embeddable]
final class StatisticsSettings
{
    /**
     * Days the visits of a day are kept, between the shortest and the longest period of the statistics (see Period).
     *  Lowering it deletes the older days at the next daily cleanup, for good.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 365])]
    #[Assert\Range(min: 7, max: 365)]
    public int $retentionDays = 365;

    /**
     * Referrer hosts counted apart for a link on a day: the visitor names the host, so forged ones would otherwise add
     *  rows without limit. At 0, no host is kept.
     *
     * @author Claude
     */
    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 100])]
    #[Assert\Range(min: 0, max: 1_000)]
    public int $referrerHosts = 100;
}
