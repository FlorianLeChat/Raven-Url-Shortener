<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Statistics\Entity\VisitCount;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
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
}
