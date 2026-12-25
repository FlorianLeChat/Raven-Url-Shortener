<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Statistics\Enum\Device;
use App\Domain\Statistics\Enum\Browser;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Statistics\Entity\VisitCount;
use App\Domain\Statistics\ValueObject\Visitor;
use App\Domain\Statistics\Enum\OperatingSystem;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Console\Tester\CommandTester;
use App\Domain\Statistics\Port\VisitCountRepository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:visits-cleanup` command on the fixtures.
 *
 * @author Claude
 */
final class VisitCountCleanupTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $tester = new CommandTester(new Application($kernel)->find('app:visits-cleanup'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('[OK] Deleted 1 visit count(s).', $tester->getDisplay());

        $visitCounts = self::getContainer()->get(EntityManagerInterface::class)->getRepository(VisitCount::class);

        self::assertSame(4, $visitCounts->count());
    }

    public function testRetentionOfTheAdministrator(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test4']);
        $visitor = new Visitor(Browser::Firefox, OperatingSystem::Linux, Device::Desktop, '');

        self::getContainer()->get(VisitCountRepository::class)->record($link, $visitor, new DateTimeImmutable('-20 days'));
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->statistics->retentionDays = 10;
        });

        new CommandTester(new Application($kernel)->find('app:visits-cleanup'))->execute([]);

        $limit = new DateTimeImmutable('-11 days');
        $days = array_map(
            static fn (VisitCount $visitCount): DateTimeImmutable => $visitCount->day,
            $entityManager->getRepository(VisitCount::class)->findAll()
        );

        self::assertNotSame([], $days);
        self::assertGreaterThan($limit, min($days));
    }
}
