<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Persistence\Repository;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Statistics\Entity\VisitCount;
use App\Domain\Statistics\ValueObject\Period;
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
