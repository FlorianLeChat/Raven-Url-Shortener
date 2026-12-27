<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use App\Domain\Statistics\Entity\VisitCount;
use App\Domain\Statistics\Enum\OperatingSystem;

/**
 * What the statistics keep of a visitor: the families of their browser, operating system and device, and the host
 *  of the page that led them to the link, empty for a direct visit. Never an IP address, a user agent or the path
 *  of the page.
 *
 * @author Claude
 */
final readonly class Visitor
{
    public function __construct(
        public Browser $browser = Browser::Other,
        public OperatingSystem $operatingSystem = OperatingSystem::Other,
        public Device $device = Device::Desktop,
        public string $referrerHost = ''
    ) {
    }

    /**
     * Describes the visitor as a link counts them past the groups of the day (see VisitCount::MAX_DAILY_GROUPS): their
     *  browser, their operating system and the site that led them become `other`. The device and a direct visit stay as
     *  they are, since they only make a few groups.
     *
     * @author Claude
     */
    public function withoutDetails(): self
    {
        $referrerHost = $this->referrerHost === '' ? '' : VisitCount::OTHER_REFERRERS;

        return new self(Browser::Other, OperatingSystem::Other, $this->device, $referrerHost);
    }
}
