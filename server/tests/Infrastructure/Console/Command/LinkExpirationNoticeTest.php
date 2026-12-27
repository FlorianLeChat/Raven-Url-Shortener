<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\MessengerWorkerRunner;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of the `app:link-expiration-notice` command on the fixtures.
 */
final class LinkExpirationNoticeTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);
        $repository->findOneBy(['slug' => 'test1'])->expiresAt = new DateTimeImmutable('+2 hours');
        $repository->findOneBy(['slug' => 'test5'])->expiresAt = new DateTimeImmutable('-1 hour');
        $repository->findOneBy(['slug' => 'test4'])->expiresAt = new DateTimeImmutable('+2 days');
        $entityManager->flush();

        $tester = new CommandTester($application->find('app:link-expiration-notice'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        self::assertStringContainsString('[OK] Sent 1 expiring and 1 expired link event(s).', $tester->getDisplay());

        self::getContainer()->get(MessengerWorkerRunner::class)->consume();

        self::assertSame(['link.expiring'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['link.expiring', 'link.expired'], self::getWebhookEvents(self::OPERATOR_WEBHOOK));

        $tester->execute([]);

        self::assertStringContainsString('[OK] Sent 0 expiring and 0 expired link event(s).', $tester->getDisplay());
    }

    public function testExecuteByBatches(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        for ($index = 0; $index < 101; $index++) {
            $link = new Link();
            $link->url = 'https://example.com';
            $link->slug = 'batch-' . $index;
            $link->expiresAt = new DateTimeImmutable('+2 hours');
            $entityManager->persist($link);
        }

        $entityManager->flush();

        $tester = new CommandTester(new Application($kernel)->find('app:link-expiration-notice'));
        $tester->execute([]);

        self::assertStringContainsString('[OK] Sent 101 expiring and', $tester->getDisplay());
    }
}
