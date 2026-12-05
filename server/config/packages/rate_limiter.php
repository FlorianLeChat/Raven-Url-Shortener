<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

$limiterPolicy = [
    'policy' => 'sliding_window',
    'interval' => '1 minute',
];

$passwordPolicy = [
    'policy' => 'sliding_window',
    'interval' => '15 minutes',
    'cache_pool' => 'cache.link_password_limiter',
];

/**
 * Every limiter is declared in every environment, but only the limiter of the link webhooks runs outside
 *  production: LimiterListener, which reads the API limiters, is registered in production only
 *  (see `config/services.php`). The webhook limiter runs whatever `RATE_LIMIT_ENABLED` says: it protects
 *  the endpoints a link creator points their webhook at (see LinkEventNotifier).
 *  The limiter of the delivery time runs always as well: its tokens are milliseconds, the time the worker spent
 *  delivering to each destination of a link (see LinkDestinationGuard).
 *  The limiters of the link passwords run always too: they count the wrong passwords sent to each link,
 *  by each client and in all (see LinkPasswordGuard).
 * The default pool, `cache.rate_limiter`, stores them in the application cache, and in Valkey alone
 *  in production (see `config/packages/cache.php`): a window lives in one store, which nothing else evicts
 *  into. When Valkey cannot be reached, the limits fail open (see LimiterListener).
 * The limiters of the link passwords use `cache.link_password_limiter` instead, the database in production:
 *  they write only on a wrong password, and they keep counting while Valkey is down, so guesses never pass
 *  unlimited to bcrypt.
 *
 * @see https://symfony.com/doc/current/rate_limiter.html
 */
return App::config([
    'framework' => [
        'rate_limiter' => [
            'read_api' => ['limit' => '%env(int:RATE_LIMIT_READ_API)%'] + $limiterPolicy,
            'write_api' => ['limit' => '%env(int:RATE_LIMIT_WRITE_API)%'] + $limiterPolicy,
            'link_webhook' => ['limit' => '%env(int:RATE_LIMIT_WEBHOOK)%'] + $limiterPolicy,
            'delivery_time' => ['policy' => 'fixed_window', 'limit' => 10_000, 'interval' => '1 minute'],
            'link_password_client' => ['limit' => 10] + $passwordPolicy,
            'link_password' => ['limit' => 100] + $passwordPolicy,
        ],
    ],
]);
