<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

$limiterPolicy = [
    'policy' => 'sliding_window',
    'interval' => '1 minute',
];

/**
 * Every limiter is declared in every environment, but only the limiter of the link webhooks runs outside
 *  production: LimiterListener, which reads the API limiters, is registered in production only
 *  (see `config/services.php`). The webhook limiter runs whatever `RATE_LIMIT_ENABLED` says: it protects
 *  the endpoints a link creator points their webhook at (see LinkEventNotifier).
 * The default pool, `cache.rate_limiter`, stores them in the application cache, the shared Valkey pool
 *  in production.
 *
 * @see https://symfony.com/doc/current/rate_limiter.html
 */
return App::config([
    'framework' => [
        'rate_limiter' => [
            'read_api' => ['limit' => '%env(int:RATE_LIMIT_READ_API)%'] + $limiterPolicy,
            'write_api' => ['limit' => '%env(int:RATE_LIMIT_WRITE_API)%'] + $limiterPolicy,
            'link_webhook' => ['limit' => '%env(int:RATE_LIMIT_WEBHOOK)%'] + $limiterPolicy,
        ],
    ],
]);
