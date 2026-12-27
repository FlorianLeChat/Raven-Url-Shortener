<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use DateTimeZone;
use DateTimeImmutable;
use Symfony\Component\Uid\Uuid;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Console\Tester\CommandTester;
use App\Infrastructure\Messaging\SendReportOutcome;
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

        $failedTransport->send(new Envelope(new SendReportOutcome(Uuid::v7())));

        $connection = self::getContainer()->get(EntityManagerInterface::class)->getConnection();

        foreach (['failed' => '-31 days', 'async' => '-31 days', 'failed ' => '-29 days'] as $queue => $age) {
            $date = new DateTimeImmutable($age, new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
            $connection->insert('messenger_messages', [
                'body' => 'unreadable',
                'headers' => '[]',
                'queue_name' => trim($queue),
                'created_at' => $date,
                'available_at' => $date,
            ]);
        }

        $tester = new CommandTester(new Application($kernel)->find('app:failed-messages-cleanup'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();

        self::assertStringContainsString('[OK] Deleted 1 failed message(s).', $tester->getDisplay());
        self::assertSame(2, $failedTransport->getMessageCount());
        self::assertSame(1, $connection->delete('messenger_messages', ['queue_name' => 'async']));
        self::assertSame(2, $connection->delete('messenger_messages', ['queue_name' => 'failed']));
    }
}
