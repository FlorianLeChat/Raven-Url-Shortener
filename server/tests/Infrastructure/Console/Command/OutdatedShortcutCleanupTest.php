<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use Doctrine\DBAL\Types\Types;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Enum\MaxVisitsAction;
use App\Tests\Mock\MessengerWorkerRunner;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:shortcut-cleanup` command on the fixtures.
 *
 * @author Florian Trayon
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

        $repository->findOneBy(['slug' => 'test3'])->expiresAt = new DateTimeImmutable('-2 days');

        for ($index = 0; $index < 100; $index++) {
            $link = new Link();
            $link->url = 'https://www.example.com/';
            $link->slug = 'expired-' . $index;
            $link->expiresAt = new DateTimeImmutable('-2 days');

            $entityManager->persist($link);
        }

        foreach (['forgotten', 'unvisited'] as $slug) {
            $link = new Link();
            $link->url = 'https://www.example.com/';
            $link->slug = $slug;

            $entityManager->persist($link);
        }

        $entityManager->flush();
        $entityManager->getConnection()->executeStatement(
            'UPDATE link SET created_at = :createdAt WHERE slug = :slug',
            ['createdAt' => new DateTimeImmutable('-2 years'), 'slug' => 'forgotten'],
            ['createdAt' => Types::DATETIMETZ_IMMUTABLE]
        );

        $command = $application->find('app:shortcut-cleanup');
        $tester = new CommandTester($command);
        $tester->execute(['--dry-run' => true]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString("Would delete shortcut 'expired-99'", $tester->getDisplay());
        self::assertStringContainsString('[OK] Would delete 103 expired shortcut link(s).', $tester->getDisplay());
        self::assertNotNull($repository->findOneBy(['slug' => 'test1']));

        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        $output = $tester->getDisplay();

        self::assertStringContainsString("Deleting shortcut 'test2' to www.youtube.com", $output);
        self::assertStringNotContainsString('watch?v=', $output);
        self::assertStringContainsString('[OK] Deleted 103 expired shortcut link(s).', $output);

        self::getContainer()->get(MessengerWorkerRunner::class)->consume();

        self::assertCount(103, self::getWebhookEvents(self::OPERATOR_WEBHOOK));

        $entityManager->clear();

        self::assertNull($repository->findOneBy(['slug' => 'test1']));
        self::assertNotNull($repository->findOneBy(['slug' => 'test4']));
        self::assertNotNull($repository->findOneBy(['slug' => 'test3']), 'A pending report keeps its link.');
        self::assertNull($repository->findOneBy(['slug' => 'expired-99']));
        self::assertNull($repository->findOneBy(['slug' => 'forgotten']));
        self::assertNotNull($repository->findOneBy(['slug' => 'unvisited']));
    }

    public function testUnvisitedLinks(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $link = new Link();
        $link->url = 'https://www.example.com/';
        $link->slug = 'quiet';

        $entityManager->persist($link);
        $entityManager->flush();

        $tester = new CommandTester(new Application($kernel)->find('app:shortcut-cleanup'));

        foreach ([[true, 60, 50, false], [true, 40, 50, true], [false, 40, 900, false]] as $case) {
            [$enabled, $days, $age, $isDeleted] = $case;

            self::changeSettings(static function (InstanceSettings $settings) use ($enabled, $days): void {
                $settings->links->unvisitedLinks->enabled = $enabled;
                $settings->links->unvisitedLinks->days = $days;
            });

            $entityManager->getConnection()->executeStatement(
                'UPDATE link SET created_at = :createdAt WHERE slug = :slug',
                ['createdAt' => new DateTimeImmutable(sprintf('-%d days', $age)), 'slug' => 'quiet'],
                ['createdAt' => Types::DATETIMETZ_IMMUTABLE]
            );

            $tester->execute(['--dry-run' => true]);

            self::assertSame($isDeleted, str_contains($tester->getDisplay(), "shortcut 'quiet'"));
        }
    }
}
