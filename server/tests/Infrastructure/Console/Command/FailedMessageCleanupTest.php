<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Console\Tester\CommandTester;
use App\Infrastructure\Messaging\SendReportOutcome;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Messenger\Bridge\Doctrine\Transport\DoctrineTransport;

/**
 * Tests of the `app:failed-messages-cleanup` command on the `failed` queue of the test database.
 */
final class FailedMessageCleanupTest extends KernelTestCase
{
    public function testExecute(): void
    {
        $kernel = self::bootKernel();

        /** @var DoctrineTransport $failedTransport */
        $failedTransport = self::getContainer()->get('messenger.transport.failed');

        foreach ($failedTransport->all() as $envelope) {
            $failedTransport->reject($envelope);
        }

        $failedTransport->send(new Envelope(new SendReportOutcome(Uuid::v7()), [
            new RedeliveryStamp(0, new DateTimeImmutable('-31 days'))
        ]));
        $failedTransport->send(new Envelope(new SendReportOutcome(Uuid::v7()), [new RedeliveryStamp(0)]));
        $failedTransport->send(new Envelope(new SendReportOutcome(Uuid::v7())));

        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        foreach (['first', 'second'] as $body) {
            $connection->insert('messenger_messages', [
                'body' => $body,
                'headers' => '[]',
                'queue_name' => 'failed',
                'created_at' => '2026-01-01 00:00:00',
                'available_at' => '2026-01-01 00:00:00',
            ]);
        }

        $tester = new CommandTester(new Application($kernel)->find('app:failed-messages-cleanup'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        self::assertStringContainsString(
            '[OK] Deleted 1 failed message(s) and 2 unreadable message(s).',
            $tester->getDisplay()
        );
        self::assertSame(2, $failedTransport->getMessageCount());
    }
}
