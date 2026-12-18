<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * The mailer sends through the mail server of the settings of the instance, read at each email by the `raven://`
 *  transport (see SettingsTransport): the administrator changes the server, its account and its password from the
 *  website, without a restart. The sender of each email is set by EmailRenderer and CriticalAlertHandler.
 * @see https://symfony.com/doc/current/mailer.html
 */
return App::config([
    'framework' => [
        'mailer' => [
            'dsn' => 'raven://default',
        ],
    ],
]);
