<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:reminder-emails-cleanup` command, with the reminder address of `test1` left unconfirmed for eight
 *  days, the one of `test2` confirmed after as long, and the one of `test3` requested yesterday. The addresses are
 *  stored encrypted.
 *
 * @author Claude
 */
final class ReminderEmailCleanupTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);

        foreach (['test1' => '-8 days', 'test2' => '-8 days', 'test3' => '-1 day'] as $slug => $requestedAt) {
            $apiKey = $repository->findOneBy(['slug' => $slug])->apiKey;
            $apiKey->reminderEmail = $slug . '@example.com';
            $apiKey->reminderRequestedAt = new DateTimeImmutable($requestedAt);
            $apiKey->reminderConfirmedAt = $slug === 'test2' ? new DateTimeImmutable() : null;
        }

        $entityManager->flush();

        $storedEmails = $entityManager->getConnection()
            ->fetchFirstColumn('SELECT reminder_email FROM link_api_key WHERE reminder_email IS NOT NULL');

        self::assertCount(3, $storedEmails);
        self::assertEmpty(preg_grep('/example\.com/', $storedEmails));

        $tester = new CommandTester($application->find('app:reminder-emails-cleanup'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        self::assertStringContainsString('[OK] Erased 1 unconfirmed reminder email(s).', $tester->getDisplay());

        $entityManager->clear();

        $emails = array_map(
            static fn (string $slug): ?string => $repository->findOneBy(['slug' => $slug])->apiKey->reminderEmail,
            ['test1', 'test2', 'test3']
        );

        self::assertSame([null, 'test2@example.com', 'test3@example.com'], $emails);
    }
}
