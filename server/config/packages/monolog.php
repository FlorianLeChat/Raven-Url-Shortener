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
 *
 * @see https://symfony.com/doc/current/logging.html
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
]);
