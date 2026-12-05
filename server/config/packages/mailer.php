<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

/**
 * The `app.mailer_sender` parameter names the API as the sender of every email, the Monolog alerts included.
 * The credentials of the DSN are encoded: the username is an email address, and the password may hold `@`, `:`
 *  or `/`.
 * @see https://symfony.com/doc/current/mailer.html
 */
return App::config([
    'parameters' => [
        'app.mailer_sender' => 'Raven Url Shortener <%env(SMTP_USERNAME)%>',
    ],
    'framework' => [
        'mailer' => [
            'dsn' => 'smtp://%env(urlencode:SMTP_USERNAME)%:%env(urlencode:SMTP_PASSWORD)%'
                . '@%env(SMTP_HOST)%:%env(SMTP_PORT)%',
            'headers' => [
                'From' => '%app.mailer_sender%',
            ],
            'enabled' => env('SMTP_ENABLED')->bool(),
            'envelope' => [
                'sender' => '%env(SMTP_USERNAME)%',
            ],
        ],
    ],
]);
