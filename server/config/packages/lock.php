<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * The `captcha` lock marks the solved CAPTCHA challenges: it is never released and expires with the challenge,
 *  so its store must keep a key between requests, honor its lifetime and be shared by every server: the database.
 * The `rate_limiter` lock serializes the updates of a limiter window, held for the length of one read and write:
 *  a file lock costs no network round trip and never fails while Valkey or the database is down, so the limits
 *  keep failing open (see LimiterListener). It serializes the workers of one container only, so two containers
 *  may each let one request past a full window at the same instant.
 *
 * @see https://symfony.com/doc/current/components/lock.html
 */
$databaseDsn = '%env(DATABASE_TYPE)%://'
    . '%env(urlencode:DATABASE_USERNAME)%:%env(urlencode:DATABASE_PASSWORD)%'
    . '@%env(DATABASE_HOST)%:%env(DATABASE_PORT)%/%env(DATABASE_NAME)%';

return App::config([
    'framework' => [
        'lock' => [
            'default' => $databaseDsn,
            'captcha' => $databaseDsn,
            'rate_limiter' => 'flock',
        ],
    ],
    'when@test' => [
        'framework' => [
            'lock' => [
                'default' => 'flock',
                'captcha' => 'in-memory',
            ],
        ],
    ],
]);
