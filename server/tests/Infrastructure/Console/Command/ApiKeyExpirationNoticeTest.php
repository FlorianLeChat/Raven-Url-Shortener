<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\ORM\EntityManagerInterface;
use App\Tests\Mock\MessengerWorkerRunner;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the `app:api-key-expiration-notice` command, with the key of `test1` and `test4` expiring within a week, the
 *  one of `test2` within a day and the one of `test3` expired an hour ago.
 *
 * @author Claude
 */
final class ApiKeyExpirationNoticeTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testExecute(): void
    {
        $kernel = self::bootKernel();
        $application = new Application($kernel);

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);
        $apiKey = $repository->findOneBy(['slug' => 'test1'])->apiKey;
        $apiKey->expiresAt = new DateTimeImmutable('+3 days');
        $repository->findOneBy(['slug' => 'test4'])->apiKey = $apiKey;
        $repository->findOneBy(['slug' => 'test2'])->apiKey->expiresAt = new DateTimeImmutable('+2 hours');
        $repository->findOneBy(['slug' => 'test3'])->apiKey->expiresAt = new DateTimeImmutable('-1 hour');
        $entityManager->flush();

        $tester = new CommandTester($application->find('app:api-key-expiration-notice'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        self::assertStringContainsString('[OK] Sent 2 expiring and 1 expired API key event(s).', $tester->getDisplay());

        self::getContainer()->get(MessengerWorkerRunner::class)->consume();

        $request = self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body'];
        $operatorEvents = self::getWebhookEvents(self::OPERATOR_WEBHOOK);
        sort($operatorEvents);

        self::assertSame('link.api_key_expiring', $request['event']);
        self::assertSame(['slugs', 'expiresAt'], array_keys($request['data']));
        self::assertEqualsCanonicalizing(['test1', 'test4'], $request['data']['slugs']);
        self::assertSame($request['data']['slugs'][0], $request['link']['slug']);
        self::assertSame($apiKey->expiresAt->format(DATE_ATOM), $request['data']['expiresAt']);
        self::assertArrayNotHasKey('apiKeyExpiresAt', $request['link']['options']);
        self::assertSame(
            ['link.api_key_expired', 'link.api_key_expiring', 'link.api_key_expiring'],
            $operatorEvents
        );

        $tester->execute([]);

        self::assertStringContainsString('[OK] Sent 0 expiring and 0 expired API key event(s).', $tester->getDisplay());
    }

    /**
     * Each key manages two links: the batches count the keys, not the rows of the join.
     */
    public function testExecuteByBatches(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);

        for ($index = 0; $index < 101; $index++) {
            $apiKey = new LinkApiKey();
            $apiKey->key = hash('sha256', 'batch-' . $index);
            $apiKey->expiresAt = new DateTimeImmutable('-1 hour');
            $entityManager->persist($apiKey);

            foreach (['a', 'b'] as $suffix) {
                $link = new Link();
                $link->url = 'https://example.com';
                $link->slug = 'batch-' . $index . $suffix;
                $link->apiKey = $apiKey;
                $entityManager->persist($link);
            }
        }

        $entityManager->flush();

        $tester = new CommandTester(new Application($kernel)->find('app:api-key-expiration-notice'));
        $tester->execute([]);

        self::assertStringContainsString('and 101 expired API key event(s).', $tester->getDisplay());
    }
}
