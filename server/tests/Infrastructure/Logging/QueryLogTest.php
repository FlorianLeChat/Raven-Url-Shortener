<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Logging;

use Monolog\Level;
use Monolog\Logger;
use Monolog\LogRecord;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of the SQL log written by QueryLogMiddleware, on the connection of the test environment.
 */
final class QueryLogTest extends KernelTestCase
{
    private Connection $connection;
    private TestHandler $handler;

    protected function setUp(): void
    {
        $this->handler = new TestHandler();

        /** @var Logger $logger */
        $logger = self::getContainer()->get('logger');
        $logger->pushHandler($this->handler);

        /** @var Connection $connection */
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        $this->connection = $connection;
    }

    /**
     * Records of the SQL log.
     *
     * @return LogRecord[]
     */
    private function getRecords(): array
    {
        return array_values(array_filter(
            $this->handler->getRecords(),
            static fn (LogRecord $record): bool => str_starts_with($record->message, 'SQL')
        ));
    }

    public function testLogStatements(): void
    {
        $this->connection->executeStatement('CREATE TEMP TABLE log_test (name TEXT, password TEXT)');
        $this->connection->beginTransaction();
        $this->connection->executeStatement(
            'INSERT INTO log_test (name, password) VALUES (?, ?)',
            ['jane@domain.com', 'hunter2']
        );
        $this->connection->executeStatement('UPDATE log_test SET password = ? WHERE name = ?', ['secret', 'jane']);
        $this->connection->commit();
        $this->connection->beginTransaction();
        $this->connection->rollBack();
        $this->connection->executeQuery('SELECT name FROM log_test');
        $this->connection->executeQuery(
            'SELECT name FROM log_test t0 WHERE t0."password" = ? AND name = ? AND name <> ? LIMIT ?',
            ['secret', 'jane', 'john', 1]
        );

        [, $begin, $insert, $update, $commit, , $rollback, $select, $filter] = $this->getRecords();

        self::assertSame('begin', $begin->context['step']);
        self::assertSame(['name' => 'j***@domain.com', 'password' => '***'], $insert->context['params']);
        self::assertSame(1, $insert->context['rows']);
        self::assertSame(['password' => '***', 'name' => 'jane'], $update->context['params']);
        self::assertSame('commit', $commit->context['step']);
        self::assertSame(Level::Warning, $rollback->level);
        self::assertSame('SELECT name FROM log_test', $select->context['sql']);
        self::assertSame(['password' => '***', 'name' => 'jane', 3 => 'john', 4 => 1], $filter->context['params']);
    }

    public function testLogFailure(): void
    {
        try {
            $this->connection->executeQuery('SELECT * FROM missing_table');
        } catch (TableNotFoundException $exception) {
            self::assertStringContainsString('missing_table', $exception->getMessage());
        }

        $record = $this->getRecords()[0];

        self::assertSame(Level::Error, $record->level);
        self::assertStringContainsString('missing_table', $record->context['error']);
    }
}
