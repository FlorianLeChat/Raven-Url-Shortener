<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Messenger\DeliverLinkEvent;
use App\Infrastructure\Messenger\PublishLinkEvents;
use App\Infrastructure\Messenger\SendReportOutcome;
use App\Infrastructure\Messenger\LinkEventDeliveryHandler;
use App\Infrastructure\Messenger\DeliveryAttemptMiddleware;
use App\Infrastructure\Messenger\EncryptedMessageSerializer;

/**
 * The events of the links and the emails of the report reviews leave the request through the `async` transport,
 *  a table of PostgreSQL read by the replicas of the `worker` service (`messenger:consume async`), apart from
 *  the periodic tasks of the `scheduler` service: a slow delivery never delays them.
 *  A delivery that fails throws, and the retry strategy of the transport tries it again after 1, 4 and 16 seconds;
 *  after the last retry the message waits in `failed` (`messenger:failed:show`) for 30 days
 *  (see FailedMessageCleanup). DeliveryAttemptMiddleware gives the handlers the number of the attempt.
 *  Both queues are encrypted (see EncryptedMessageSerializer).
 * The table is created by a migration: `auto_setup` stays off, the API never alters the schema itself.
 *  The worker of `async` waits on LISTEN/NOTIFY: the transport sends `pg_notify()` with each new message, which
 *  the worker receives within its `get_notify_timeout` (run with `--sleep=0`, it blocks there instead of sleeping).
 *  It reads the table only for a notification, or every `check_delayed_interval` for the delayed retries.
 * The test environment keeps the `async` queue in memory, consumed at the end of each request and command
 *  by `tests/Mock/MessengerWorkerRunner`; `failed` stays in the database, where FailedMessageCleanup lists it.
 *
 * @see https://symfony.com/doc/current/messenger.html
 */
$doctrineTransport = static fn (string $queueName, array $options = []): array => [
    'dsn' => 'doctrine://default',
    'serializer' => EncryptedMessageSerializer::class,
    'options' => [
        'queue_name' => $queueName,
        'auto_setup' => false,
    ] + $options,
];


return App::config([
    'framework' => [
        'messenger' => [
            'failure_transport' => 'failed',
            'transports' => [
                'async' => $doctrineTransport('async', [
                    'get_notify_timeout' => 1000,
                    'check_delayed_interval' => 5000,
                ]) + [
                    'retry_strategy' => [
                        'max_retries' => LinkEventDeliveryHandler::MAX_RETRIES,
                        'delay' => 1000,
                        'multiplier' => 4,
                    ],
                ],
                'failed' => $doctrineTransport('failed'),
            ],
            'routing' => [
                DeliverLinkEvent::class => 'async',
                PublishLinkEvents::class => 'async',
                SendReportOutcome::class => 'async',
            ],
            'buses' => [
                'messenger.bus.default' => [
                    'middleware' => ['doctrine_ping_connection', DeliveryAttemptMiddleware::class],
                ],
            ],
        ],
    ],
    'when@test' => [
        'framework' => [
            'messenger' => [
                'transports' => [
                    'async' => [
                        'dsn' => 'in-memory://?serialize=true',
                        'retry_strategy' => [
                            'delay' => 0,
                        ],
                    ],
                ],
            ],
        ],
    ],
]);
