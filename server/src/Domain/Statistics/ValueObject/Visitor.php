<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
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
}
