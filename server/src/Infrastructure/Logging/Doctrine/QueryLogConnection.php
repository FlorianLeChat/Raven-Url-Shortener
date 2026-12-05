<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging\Doctrine;

use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;

/**
 * Connection logging its statements and its transactions (see QueryLog).
 */
final class QueryLogConnection extends AbstractConnectionMiddleware
{
    public function __construct(Connection $connection, private readonly QueryLog $queryLog)
    {
        parent::__construct($connection);
    }

    public function prepare(string $sql): Statement
    {
        return new QueryLogStatement(parent::prepare($sql), $this->queryLog, $sql);
    }

    public function query(string $sql): Result
    {
        return $this->queryLog->measure($sql, [], fn (): Result => parent::query($sql));
    }

    public function exec(string $sql): int|string
    {
        return $this->queryLog->measure($sql, [], fn (): int|string => parent::exec($sql));
    }

    public function beginTransaction(): void
    {
        $this->queryLog->transaction('begin');

        parent::beginTransaction();
    }

    public function commit(): void
    {
        parent::commit();

        $this->queryLog->transaction('commit');
    }

    public function rollBack(): void
    {
        parent::rollBack();

        $this->queryLog->transaction('rollback');
    }
}
