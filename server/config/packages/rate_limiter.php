<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

$passwordPolicy = [
    'policy' => 'sliding_window',
    'interval' => '15 minutes',
    'cache_pool' => 'cache.link_password_limiter',
    'lock_factory' => 'lock.rate_limiter.factory',
];

/**
 * The limiters whose limit is a setting of the instance are not declared here: the read and write limiters of the API
 *  and the limiter of the link webhooks are SettingsRateLimiterFactory services (see `config/services.php`), which
 *  read their limit at each request, and store their windows in `cache.rate_limiter` like the ones below.
 * Only the limiter of the link webhooks runs outside production: LimiterListener, which reads the API limiters, is
 *  registered in production only. The webhook limiter runs whether the API limits are on or not: it protects the
 *  endpoints a link creator points their webhook at (see LinkEventNotifier).
 *  The limiter of the delivery time runs always as well: its tokens are milliseconds, the time the worker spent
 *  delivering to each destination of a link (see LinkDestinationGuard).
 *  The limiter of the Discord webhooks runs always too, at the pace Discord accepts messages (see
 *  LinkDestinationGuard).
 *  The limiters of the link passwords run always too: they count the wrong passwords sent to each link,
 *  by each client and in all (see LinkPasswordGuard).
 *  The limiter of the checks with Google Safe Browsing runs always as well, by client: they share the quota Google gives
 *  the instance (see ClientThreatCheckLimiter).
 * The default pool, `cache.rate_limiter`, stores them in the application cache, and in Valkey alone
 *  in production (see `config/packages/cache.php`): a window lives in one store, which nothing else evicts
 *  into. When Valkey cannot be reached, the limits fail open (see LimiterListener).
 * The limiters of the link passwords use `cache.link_password_limiter` instead, the database in production:
 *  they write only on a wrong password, and they keep counting while Valkey is down, so guesses never pass
 *  unlimited to bcrypt.
 * Every limiter locks its window with the `rate_limiter` lock (see `config/packages/lock.php`).
 *
 * @see https://symfony.com/doc/current/rate_limiter.html
 */
return App::config([
    'framework' => [
        'rate_limiter' => [
            'delivery_time' => [
                'policy' => 'fixed_window',
                'limit' => 10_000,
                'interval' => '1 minute',
                'lock_factory' => 'lock.rate_limiter.factory',
            ],
            'discord_webhook' => [
                'policy' => 'sliding_window',
                'limit' => 30,
                'interval' => '1 minute',
                'lock_factory' => 'lock.rate_limiter.factory',
            ],
            'threat_check' => [
                'policy' => 'sliding_window',
                'limit' => 200,
                'interval' => '1 day',
                'lock_factory' => 'lock.rate_limiter.factory',
            ],
            'link_password_client' => ['limit' => 10] + $passwordPolicy,
            'link_password' => ['limit' => 100] + $passwordPolicy,
        ],
    ],
]);
