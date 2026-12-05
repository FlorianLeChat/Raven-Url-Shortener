<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Console\Command;

use Doctrine\DBAL\Connection;
use App\Tests\TestHelperTrait;
use Doctrine\DBAL\DriverManager;
use App\Tests\Mock\UnreachableCachePool;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use App\Infrastructure\Persistence\InstanceCounters;
use App\Infrastructure\Console\Command\StatusCommand;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Messenger\Transport\Receiver\MessageCountAwareInterface;

/**
 * Tests of the `app:status` command on the fixtures.
 */
final class StatusCommandTest extends KernelTestCase
{
    use TestHelperTrait;

    public function testHealthyStatus(): void
    {
        $kernel = self::bootKernel();

        self::loadFixtures($kernel->getProjectDir());

        $tester = new CommandTester(new Application($kernel)->find('app:status'));
        $tester->execute([]);

        $tester->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression(
            '/encryption\s+OK\s+every link secret is encrypted/',
            $tester->getDisplay()
        );

        self::getContainer()->get(Connection::class)->executeStatement("UPDATE link_webhook SET secret = 'clear'");

        $tester->execute(['--format' => 'json']);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());

        $status = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);

        self::assertFalse($status['healthy']);
        self::assertSame('OK', $status['checks']['database']['status']);
        self::assertSame('OK', $status['checks']['cache']['status']);
        self::assertSame(
            '1 link secret(s) in clear: run app:link-secrets-encrypt',
            $status['checks']['encryption']['detail']
        );
        self::assertSame(5, $status['counters']['links']);
        self::assertSame(1, $status['counters']['links disabled']);
        self::assertSame(1, $status['counters']['reports pending']);
        self::assertSame(2, $status['counters']['access keys active']);
    }

    public function testUnhealthyStatus(): void
    {
        $key = $_ENV['ENCRYPTION_KEY'];
        $_SERVER['ENCRYPTION_KEY'] = $_ENV['ENCRYPTION_KEY'] = '';

        try {
            self::bootKernel();
        } finally {
            $_SERVER['ENCRYPTION_KEY'] = $_ENV['ENCRYPTION_KEY'] = $key;
        }

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => '/missing/directory/data.db']);
        $failedTransport = $this->createStub(MessageCountAwareInterface::class);
        $failedTransport->method('getMessageCount')->willReturn(2);

        $command = new StatusCommand(
            $connection,
            new UnreachableCachePool(),
            $failedTransport,
            self::getContainer()->get(InstanceCounters::class)
        );
        $tester = new CommandTester($command);
        $tester->execute([]);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());

        $output = $tester->getDisplay();

        self::assertMatchesRegularExpression('/database\s+FAILED\s+\w+Exception/', $output);
        self::assertMatchesRegularExpression('/cache\s+FAILED\s+unreachable/', $output);
        self::assertMatchesRegularExpression('/encryption\s+FAILED\s+ENCRYPTION_KEY is empty/', $output);
        self::assertMatchesRegularExpression('/failed messages\s+WARNING\s+2 message\(s\)/', $output);
        self::assertStringNotContainsString('links disabled', $output);
    }
}
