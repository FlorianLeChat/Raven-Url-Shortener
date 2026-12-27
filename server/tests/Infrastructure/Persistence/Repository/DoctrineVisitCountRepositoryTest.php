<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Entity\Link;
use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use App\Domain\Statistics\Entity\VisitCount;
use App\Domain\Statistics\ValueObject\Period;
use App\Domain\Statistics\Enum\VisitDimension;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Statistics\Enum\OperatingSystem;
use App\Domain\Instance\Entity\InstanceSettings;
use App\Domain\Statistics\Port\VisitCountRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the referrers DoctrineVisitCountRepository counts, on `test4`, a link of LinkFixture.
 *
 * @author Claude
 */
final class DoctrineVisitCountRepositoryTest extends KernelTestCase
{
    use TestHelperTrait;

    private VisitCountRepository $repository;

    private Link $link;

    protected function setUp(): void
    {
        parent::setUp();

        self::loadFixtures(self::bootKernel()->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        $this->repository = self::getContainer()->get(VisitCountRepository::class);
        $this->link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test4']);
    }

    /**
     * Counts a visit of the link sent by the host.
     *
     * @author Claude
     */
    private function visit(string $host, string $day = 'today', Browser $browser = Browser::Firefox): void
    {
        $visitor = new Visitor($browser, OperatingSystem::Linux, Device::Desktop, $host);

        $this->repository->record($this->link, $visitor, new DateTimeImmutable($day));
    }

    /**
     * Past the limit, a new host joins the others, while a direct visit and a known host still count as before, and
     *  the next day starts again.
     */
    public function testReferrerHostsLimit(): void
    {
        $period = new Period(7);
        $before = $this->repository->countOrigins($period, $this->link);

        for ($index = 0; $index < 105; $index++) {
            $this->visit(sprintf('site-%03d.example.com', $index), 'yesterday');
        }

        $this->visit('site-000.example.com', 'yesterday');
        $this->visit('site-000.example.com', 'yesterday', Browser::Chrome);
        $this->visit('', 'yesterday');
        $this->visit('site-104.example.com');

        $origins = $this->repository->countOrigins($period, $this->link);
        $hosts = $this->repository->findTopReferrers($period, 1000, $this->link);

        self::assertSame($before['direct'] + 1, $origins['direct']);
        self::assertSame($before['external'] + 108, $origins['external']);
        self::assertSame(5, $hosts[VisitCount::OTHER_REFERRERS]);
        self::assertSame(3, $hosts['site-000.example.com']);
        self::assertSame(1, $hosts['site-104.example.com']);
        self::assertArrayNotHasKey('site-103.example.com', $hosts);
        self::assertArrayNotHasKey('', $hosts);
        self::assertSame(
            [VisitCount::OTHER_REFERRERS => 5, 'site-000.example.com' => 3],
            $this->repository->findTopReferrers($period, 2, $this->link)
        );
    }

    /**
     * Past the groups of the day, a new group joins the others of its device, a direct visit stays a direct one, and a
     *  group already counted still counts as before.
     */
    public function testDailyGroupsLimit(): void
    {
        $day = new DateTimeImmutable('yesterday');
        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $countGroups = fn (): int => (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM visit_count WHERE link_id = :link AND day = :day',
            ['link' => $this->link->id, 'day' => $day],
            ['link' => UuidType::NAME, 'day' => Types::DATE_IMMUTABLE]
        );

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->statistics->referrerHosts = 1_000;
        });

        for ($index = $countGroups(); $index < VisitCount::MAX_DAILY_GROUPS; $index++) {
            $this->visit(sprintf('site-%04d.example.com', $index), 'yesterday');
        }

        $period = new Period(7);
        $origins = $this->repository->countOrigins($period, $this->link);
        $browsers = $this->repository->countBy(VisitDimension::Browser, $period, $this->link);

        $this->visit('site-0999.example.com', 'yesterday');
        $this->visit('site-1000.example.com', 'yesterday');
        $this->visit('site-1001.example.com', 'yesterday', Browser::Safari);
        $this->visit('', 'yesterday', Browser::Samsung);

        $hosts = $this->repository->findTopReferrers($period, 1_001, $this->link);
        $newBrowsers = $this->repository->countBy(VisitDimension::Browser, $period, $this->link);
        $newOrigins = $this->repository->countOrigins($period, $this->link);

        self::assertSame(VisitCount::MAX_DAILY_GROUPS + 2, $countGroups());
        self::assertSame(2, $hosts['site-0999.example.com']);
        self::assertSame(2, $hosts[VisitCount::OTHER_REFERRERS]);
        self::assertArrayNotHasKey('site-1000.example.com', $hosts);
        self::assertSame(($browsers['other'] ?? 0) + 3, $newBrowsers['other']);
        self::assertSame($browsers['safari'] ?? 0, $newBrowsers['safari'] ?? 0);
        self::assertSame([$origins['direct'] + 1, $origins['external'] + 3], array_values($newOrigins));
    }

    public function testReferrerHostsLimitOfTheAdministrator(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->statistics->referrerHosts = 0;
        });

        $this->visit('site-000.example.com');

        $hosts = $this->repository->findTopReferrers(new Period(7), 1000, $this->link);

        self::assertSame(1, $hosts[VisitCount::OTHER_REFERRERS]);
        self::assertArrayNotHasKey('site-000.example.com', $hosts);
    }
}
