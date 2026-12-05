<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging\Doctrine;

use Monolog\Logger;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsMiddleware;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * DBAL middleware writing the SQL log (see QueryLog) on the `app` channel, so each statement carries the request
 *  identifier like the other records. It replaces the logging of DoctrineBundle, turned off in
 *  `config/packages/doctrine.php`, which wrote the parameters in clear.
 */
#[AsMiddleware]
final readonly class QueryLogMiddleware implements Middleware
{
    public function __construct(#[Autowire(service: 'logger')] private Logger $logger)
    {
    }

    public function wrap(Driver $driver): Driver
    {
        return new QueryLogDriver($driver, new QueryLog($this->logger));
    }
}
