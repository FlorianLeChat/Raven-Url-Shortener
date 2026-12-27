<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Security\RateLimiterLockFactory;

/**
 * The limiters whose limit is a setting of the instance are not declared here: the cases of the RateLimit enum are
 *  SettingsRateLimiterFactory services (see `config/services.php`), which read their limit at each request. They store
 *  their windows in `cache.rate_limiter` like the ones below, except those of the link passwords.
 * The read and write limiters of the API are the only ones that never run outside production: LimiterListener, which
 *  reads them, is registered in production only. The webhook limiter runs whether the API limits are on or not: it
 *  protects the endpoints a link creator points their webhook at (see LinkEventNotifier).
 *  The limiter of the delivery time runs always as well: its tokens are milliseconds, the time the worker spent
 *  delivering to each destination of a link (see LinkDestinationGuard).
 *  The limiter of the Discord webhooks runs always too, at the pace Discord accepts messages (see
 *  LinkDestinationGuard).
 *  The limiters of the link passwords run always too: they count the wrong passwords sent to each link,
 *  by each client and in all, and every password checked for a client, right or wrong (see LinkPasswordGuard).
 *  These limiters always run too, those of the RateLimit enum included:
 *  - the checks with Google Safe Browsing made for a client, which share the quota Google gives the instance (see
 *    ClientThreatCheckLimiter);
 *  - the links a client and its IPv6 block create, and those an AI assistant creates without a CAPTCHA (see
 *    ClientLinkCreationLimiter);
 *  - the links created on the instance in an hour, counted and never refused (see CaptchaDifficulty);
 *  - the new links to one site, from one client and from all of them (see DailySiteLinkLimiter);
 *  - the target URLs, webhooks and MQTT brokers the API checks for a client and its IPv6 block (see
 *    ClientOutboundCheckLimiter);
 *  - the reports a client files on a link and in a day (see ClientReportLimiter and ClientDailyReportLimiter);
 *  - the visits of a client that a link with a visit limit counts (see ClientVisitLimiter);
 *  - the confirmations sent to a reminder address (see ReminderConfirmationBatch).
 * The default pool, `cache.rate_limiter`, stores them in the application cache, and in Valkey then in the database in
 *  production (see `config/packages/cache.php`): they keep counting while Valkey is down. They fail open only when both
 *  stores are (see LimiterListener).
 * The limiters of the link passwords use `cache.link_password_limiter` instead, the database alone in production, so no
 *  password passes unlimited to bcrypt.
 * Every limiter locks its window with a file, one of a fixed number (see RateLimiterLockFactory). A file lock costs no
 *  network round trip and never fails while Valkey or the database is down, so the limits keep failing open. It
 *  serializes the workers of one container only, so two containers may each let one request past a full window at the
 *  same instant.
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
                'lock_factory' => RateLimiterLockFactory::class,
            ],
            'discord_webhook' => [
                'policy' => 'sliding_window',
                'limit' => 30,
                'interval' => '1 minute',
                'lock_factory' => RateLimiterLockFactory::class,
            ],
            'creation_pace' => [
                'policy' => 'sliding_window',
                'limit' => 1_000,
                'interval' => '1 hour',
                'lock_factory' => RateLimiterLockFactory::class,
            ],

            'link_visit' => [
                'policy' => 'fixed_window',
                'limit' => 1,
                'interval' => '30 days',
                'lock_factory' => RateLimiterLockFactory::class,
            ],
            'reminder_confirmation' => [
                'policy' => 'fixed_window',
                'limit' => 1,
                'interval' => '1 day',
                'lock_factory' => RateLimiterLockFactory::class,
            ],

        ],
    ],
]);
