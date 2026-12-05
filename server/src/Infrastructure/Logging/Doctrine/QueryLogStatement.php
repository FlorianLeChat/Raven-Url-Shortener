<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging\Doctrine;

use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use Doctrine\DBAL\Driver\Middleware\AbstractStatementMiddleware;

/**
 * Prepared statement logging each execution with the values bound to it (see QueryLog).
 */
final class QueryLogStatement extends AbstractStatementMiddleware
{
    /**
     * @var array<int|string, mixed> Values bound to the statement, by position or name.
     */
    private array $params = [];

    public function __construct(Statement $statement, private readonly QueryLog $queryLog, private readonly string $sql)
    {
        parent::__construct($statement);
    }

    public function bindValue(int|string $param, mixed $value, ParameterType $type): void
    {
        $this->params[$param] = $value;

        parent::bindValue($param, $value, $type);
    }

    public function execute(): Result
    {
        return $this->queryLog->measure($this->sql, $this->params, fn (): Result => parent::execute());
    }
}
