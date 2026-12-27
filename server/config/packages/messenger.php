<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Messaging\DeliverLinkEvent;
use App\Infrastructure\Messaging\PublishLinkEvents;
use App\Infrastructure\Messaging\SendReportOutcome;
use App\Infrastructure\Messaging\SendApiKeyReminder;
use App\Infrastructure\Messaging\SendReminderConfirmation;
use App\Infrastructure\Messaging\LinkEventDeliveryHandler;
use App\Infrastructure\Messaging\DeliveryAttemptMiddleware;
use App\Infrastructure\Messaging\EncryptedMessageSerializer;

/**
 * The events of the links leave the request through the `async` transport, the emails of the report reviews and the
 *  reminder emails through `emails`. Both are queues of one PostgreSQL table, read by the replicas of the `worker`
 *  service (`messenger:consume emails async`), apart from the periodic tasks of the `scheduler` service: a slow
 *  delivery never delays them. The order of the command is the priority: a worker looks for an email before each
 *  delivery, so an email waits for the delivery in progress at most.
 *  A delivery that fails throws, and the retry strategy of the transport tries it again after 1, 4 and 16 seconds;
 *  after the last retry the message waits in `failed` (`messenger:failed:show`) for 30 days
 *  (see FailedMessageCleanup). DeliveryAttemptMiddleware gives the handlers the number of the attempt.
 *  Every queue is encrypted (see EncryptedMessageSerializer).
 * The table is created by a migration: `auto_setup` stays off, the API never alters the schema itself.
 *  The worker of `async` waits on LISTEN/NOTIFY: the transport sends `pg_notify()` with each new message, which
 *  the worker receives within its `get_notify_timeout` (run with `--sleep=0`, it blocks there instead of sleeping).
 *  It reads the table only for a notification, or every `check_delayed_interval` for the delayed retries.
 *  `emails` does without: the queues of a table share one notification channel, where a worker listening for both
 *  would lose the notifications of one while it waits for the other. An idle worker reads `emails` each time the
 *  wait of `async` ends, about once a second.
 * The test environment keeps `async` and `emails` in memory, consumed at the end of each request and command
 *  by `tests/Mock/MessengerWorkerRunner`; `failed` stays in the database, where FailedMessageCleanup deletes its old
 *  messages.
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

$retryStrategy = [
    'max_retries' => LinkEventDeliveryHandler::MAX_RETRIES,
    'delay' => 1000,
    'multiplier' => 4,
];

$inMemoryTransport = [
    'dsn' => 'in-memory://?serialize=true',
    'retry_strategy' => [
        'delay' => 0,
    ],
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
                    'retry_strategy' => $retryStrategy,
                ],
                'emails' => $doctrineTransport('emails', ['use_notify' => false]) + [
                    'retry_strategy' => $retryStrategy,
                ],
                'failed' => $doctrineTransport('failed'),
            ],
            'routing' => [
                DeliverLinkEvent::class => 'async',
                PublishLinkEvents::class => 'async',
                SendReportOutcome::class => 'emails',
                SendApiKeyReminder::class => 'emails',
                SendReminderConfirmation::class => 'emails',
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
                    'async' => $inMemoryTransport,
                    'emails' => $inMemoryTransport,
                ],
            ],
        ],
    ],
]);
