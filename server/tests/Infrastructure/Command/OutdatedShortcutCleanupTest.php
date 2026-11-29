<?php

namespace App\Tests\Infrastructure\Command;

use App\Domain\Entity\Link;
use App\Tests\TestHelperTrait;
use App\Domain\Enum\MaxVisitsAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:shortcut-cleanup` command on the fixtures.
 */
final class OutdatedShortcutCleanupTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);

        foreach (['test1' => MaxVisitsAction::Delete, 'test4' => MaxVisitsAction::Expire] as $slug => $action) {
            $link = $repository->findOneBy(['slug' => $slug]);
            $link->visits = 3;
            $link->maxVisits = 2;
            $link->maxVisitsAction = $action;
        }

        $entityManager->flush();

        $command = $application->find('app:shortcut-cleanup');
        $tester = new CommandTester($command);
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        $output = $tester->getDisplay();

        self::assertStringContainsString('Deleting shortcut', $output);
        self::assertStringContainsString('[OK] Deleted 2 expired shortcut link(s).', $output);

        $entityManager->clear();

        self::assertNull($repository->findOneBy(['slug' => 'test1']));
        self::assertNotNull($repository->findOneBy(['slug' => 'test4']));
    }
}
