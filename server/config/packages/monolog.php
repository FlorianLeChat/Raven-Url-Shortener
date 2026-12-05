<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Psr\Log\LogLevel;

/**
 * One daily file in `logs/`, kept 31 days, in the line format of `monolog.formatter.raven_line`
 *  (`config/services.php`), at the level of `LOG_LEVEL`: `debug` to diagnose a deployment, `info` otherwise.
 * The channels of the framework that repeat or leak what the API logs itself are left out: `event` and `request`
 *  (RequestLogSubscriber writes one line per request), `doctrine` (QueryLogMiddleware writes the SQL log with
 *  sanitized parameters), `http_client` (full URLs; the outbound calls log their host) and `lock`. The `messenger`
 *  channel keeps its warnings and errors only: its `info` lines repeat each queued event and email, up to sixteen
 *  lines a visit, while the handlers log the deliveries themselves.
 * In production, a `critical` record also sends an email to the administrator, its subject naming the deployment,
 *  except on the `messenger` channel: Messenger logs at `critical` every delivery that used its retries, such as
 *  the events of a webhook of a link creator that stays down, which is the creator's business; the message waits
 *  in the `failed` queue and the line stays in the log file.
 *
 * @see https://symfony.com/doc/current/logging.html
 * @see https://symfony.com/doc/current/logging/monolog_email.html
 */
return App::config([
    'monolog' => [
        'handlers' => [
            'rotation_handler' => [
                'type' => 'rotating_file',
                'level' => '%env(LOG_LEVEL)%',
                'max_files' => 31,
                'filename_format' => '{date}',
                'formatter' => 'monolog.formatter.raven_line',
                'channels' => [
                    'elements' => ['!event', '!request', '!doctrine', '!http_client', '!lock', '!messenger'],
                ],
            ],
            'messenger_handler' => [
                'type' => 'rotating_file',
                'level' => LogLevel::WARNING,
                'max_files' => 31,
                'filename_format' => '{date}',
                'formatter' => 'monolog.formatter.raven_line',
                'channels' => [
                    'elements' => ['messenger'],
                ],
            ],
            'console_handler' => [
                'type' => 'console',
                'process_psr_3_messages' => [
                    'enabled' => false,
                ],
                'channels' => [
                    'elements' => ['!event', '!doctrine'],
                ],
            ],
        ],
    ],
    'when@prod' => [
        'monolog' => [
            'handlers' => [
                'critical_handler' => [
                    'type' => 'fingers_crossed',
                    'handler' => 'deduplication_handler',
                    'action_level' => LogLevel::CRITICAL,
                    'channels' => [
                        'elements' => ['!messenger'],
                    ],
                ],
                'deduplication_handler' => [
                    'type' => 'deduplication',
                    'handler' => 'symfony_mailer',
                ],
                'symfony_mailer' => [
                    'type' => 'symfony_mailer',
                    'level' => LogLevel::INFO,
                    'subject' => '[%env(ENVIRONMENT)%] An Error Occurred! %%message%%',
                    'enabled' => env('SMTP_ENABLED')->bool(),
                    'to_email' => ['%env(SMTP_USERNAME)%'],
                    'from_email' => '%app.mailer_sender%',
                    'formatter' => 'monolog.formatter.html',
                    'content_type' => 'text/html',
                ],
            ],
        ],
    ],
]);
