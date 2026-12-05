<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging\Doctrine;

use SensitiveParameter;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Driver whose connections write the SQL log (see QueryLogMiddleware).
 */
final class QueryLogDriver extends AbstractDriverMiddleware
{
    public function __construct(Driver $driver, private readonly QueryLog $queryLog)
    {
        parent::__construct($driver);
    }

    /**
     * {@inheritDoc}
     */
    public function connect(#[SensitiveParameter] array $params): Connection
    {
        return new QueryLogConnection(parent::connect($params), $this->queryLog);
    }
}
