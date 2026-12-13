<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Fixture;

use DateTimeZone;
use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Bundle\FixturesBundle\Fixture;
use App\Domain\Statistics\Entity\VisitCount;
use App\Domain\Statistics\Enum\OperatingSystem;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;

/**
 * Visits of `link1` (12 in all) and `link2` (3) over the last days, with a direct and an external referrer, and a
 *  group of `link1` older than any period of the statistics.
 *
 * @author Claude
 */
final class VisitCountFixture extends Fixture implements DependentFixtureInterface
{
    /**
     * Groups of visits: the link, the age of the day in days, the browser, the operating system, the device,
     *  the referrer host and the visits.
     *
     * @var list<array{string, int, Browser, OperatingSystem, Device, string, int}>
     */
    private const array GROUPS = [
        ['link1', 0, Browser::Firefox, OperatingSystem::Linux, Device::Desktop, '', 4],
        ['link1', 0, Browser::Safari, OperatingSystem::Ios, Device::Mobile, 't.co', 3],
        ['link1', 2, Browser::Chrome, OperatingSystem::Android, Device::Mobile, 'linkedin.com', 5],
        ['link1', 400, Browser::Chrome, OperatingSystem::Windows, Device::Desktop, '', 9],
        ['link2', 1, Browser::Edge, OperatingSystem::Windows, Device::Desktop, '', 3]
    ];

    public function getDependencies(): array
    {
        return [LinkFixture::class];
    }

    /**
     * Saves the groups of visits.
     *
     * @author Claude
     */
    public function load(ObjectManager $manager): void
    {
        $today = new DateTimeImmutable('today', new DateTimeZone('UTC'));

        foreach (self::GROUPS as [$reference, $age, $browser, $system, $device, $referrer, $visits]) {
            $visitCount = new VisitCount();
            $visitCount->link = $this->getReference($reference, Link::class);
            $visitCount->day = $today->modify(sprintf('-%d days', $age));
            $visitCount->browser = $browser;
            $visitCount->operatingSystem = $system;
            $visitCount->device = $device;
            $visitCount->referrerHost = $referrer;
            $visitCount->visits = $visits;

            $manager->persist($visitCount);
        }

        $manager->flush();
    }
}
