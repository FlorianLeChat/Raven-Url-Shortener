<?php

declare(strict_types=1);

namespace App\Domain\Statistics\Entity;

use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\Mapping as ORM;
use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use App\Domain\Statistics\Enum\OperatingSystem;

/**
 * Visits of a link on a day (UTC) by visitors sharing a browser, an operating system, a device and a referrer host:
 *  the statistics count visits by group and never keep a visit on its own, so no row describes one visitor.
 * The unique index names the group, which a visit increments in a single write (see VisitCountRepository).
 *  The day is indexed for the cleanup and the statistics of the instance. The rows are deleted with their link.
 *
 * @author Claude
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(
    name: 'visit_count_group_idx',
    fields: ['link', 'day', 'browser', 'operatingSystem', 'device', 'referrerHost']
)]
#[ORM\Index(name: 'visit_count_day_idx', fields: ['day'])]
class VisitCount
{
    /**
     * Referrer host of the visits sent by the hosts beyond the limit of the day (see StatisticsSettings): without a
     *  dot, it is no host name.
     *
     * @author Claude
     */
    public const string OTHER_REFERRERS = 'other';

    /**
     * Groups counted apart for a link on a day: the visitor names its browser and its referrer, so forged ones would
     *  otherwise add rows without limit. Past them, a visit of a new group counts among the others (see
     *  Visitor::withoutDetails()).
     *
     * @author Claude
     */
    public const int MAX_DAILY_GROUPS = 1_000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    public private(set) ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Link $link;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public DateTimeImmutable $day;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: Browser::class)]
    public Browser $browser = Browser::Other;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: OperatingSystem::class)]
    public OperatingSystem $operatingSystem = OperatingSystem::Other;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: Device::class)]
    public Device $device = Device::Desktop;

    /**
     * Host of the page that led to the link, OTHER_REFERRERS past the limit of the day, or empty for a direct visit: an
     *  empty string rather than `NULL`, which the unique index would hold as distinct from any other row.
     */
    #[ORM\Column(type: Types::STRING, length: 253, options: ['default' => ''])]
    public string $referrerHost = '';

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    public int $visits = 0;
}
