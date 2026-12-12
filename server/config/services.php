<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Deployment;
use Monolog\Formatter\LineFormatter;
use App\Tests\Mock\DnsRecordResolver;
use App\Responder\ServerIndexResponder;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Tests\Mock\MessengerWorkerRunner;
use App\Infrastructure\Http\OriginListener;
use App\Infrastructure\Messaging\MqttTarget;
use App\Infrastructure\Mailer\EmailRenderer;
use App\Infrastructure\Http\LimiterListener;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Http\ExceptionListener;
use App\Infrastructure\Messaging\WebhookSender;
use App\Infrastructure\Messaging\MqttPublisher;
use App\Infrastructure\Http\AdminRouteListener;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Infrastructure\Mailer\ReportReviewMailer;
use App\Infrastructure\Mailer\ReminderEmailMailer;
use App\Infrastructure\Security\LinkPasswordGuard;
use App\Infrastructure\Messaging\MqttClientFactory;
use App\Infrastructure\Messaging\LinkEventNotifier;
use App\Infrastructure\Console\Command\StatusCommand;
use App\Infrastructure\Messaging\LinkDestinationGuard;
use App\Infrastructure\Http\RequestShortenerAddresses;
use App\Infrastructure\Console\Command\UserReportSummary;
use App\Infrastructure\Console\Command\TrustRequestSummary;
use App\Infrastructure\Messaging\LinkEventDeliveryHandler;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;
use App\Infrastructure\Console\Command\FailedMessageCleanup;
use App\Infrastructure\Messaging\EncryptedMessageSerializer;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Doctrine\DBAL\Driver\AbstractSQLiteDriver\Middleware\EnableForeignKeys;

/**
 * @see https://symfony.com/doc/current/service_container.html
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('app.private_api', '%env(bool:PRIVATE_API)%')
        ->set('app.captcha_enabled', '%env(bool:CAPTCHA_ENABLED)%')
        ->set('app.captcha_hmac', '%env(string:CAPTCHA_HMAC)%')
        ->set('app.encryption_key', '%env(string:ENCRYPTION_KEY)%');

    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $excludes = [];

    if ($container->env() === 'prod') {
        $excludes[] = '../src/Infrastructure/Persistence/Fixture';
    }

    $services->load('App\\', '../src/')
        ->exclude($excludes);

    $services->set(FailedMessageCleanup::class)
        ->arg('$failedTransport', service('messenger.transport.failed'));

    $services->set(StatusCommand::class)
        ->arg('$failedTransport', service('messenger.transport.failed'));

    $services->set(UserReportSummary::class)
        ->bind('bool $isSmtpEnabled', '%env(bool:SMTP_ENABLED)%')
        ->bind('string $smtpUsername', '%env(string:SMTP_USERNAME)%')
        ->bind('string $locale', '%kernel.default_locale%')
        ->tag('console.command');

    $services->set(TrustRequestSummary::class)
        ->bind('bool $isSmtpEnabled', '%env(bool:SMTP_ENABLED)%')
        ->bind('string $smtpUsername', '%env(string:SMTP_USERNAME)%')
        ->bind('string $locale', '%kernel.default_locale%')
        ->tag('console.command');

    $services->set(EmailRenderer::class)
        ->bind('string $logoPath', '%kernel.project_dir%/templates/emails/images/raven.png')
        ->bind('string $siteUrl', '%env(string:FRONTEND_URL)%');

    $services->set(RequestShortenerAddresses::class)
        ->bind('string $siteUrl', '%env(string:FRONTEND_URL)%');

    $services->set(ReportReviewMailer::class)
        ->bind('bool $isSmtpEnabled', '%env(bool:SMTP_ENABLED)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'dispatchQueuedOutcomes'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'dispatchQueuedOutcomes']);

    $services->set(ReminderEmailMailer::class)
        ->bind('bool $isSmtpEnabled', '%env(bool:SMTP_ENABLED)%')
        ->bind('string $siteUrl', '%env(string:FRONTEND_URL)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'dispatchQueuedEmails'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'dispatchQueuedEmails']);

    $services->set(LinkEventNotifier::class)
        ->bind('bool $isWebhookEnabled', '%env(bool:ADMIN_WEBHOOK_ENABLED)%')
        ->bind('string $operatorUrl', '%env(string:ADMIN_WEBHOOK_URL)%')
        ->bind('array $operatorEvents', '%env(csv:ADMIN_WEBHOOK_EVENTS)%')
        ->bind('array $mqttEvents', '%env(csv:ADMIN_MQTT_EVENTS)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'dispatchQueuedEvents'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'dispatchQueuedEvents']);

    $services->set(WebhookSender::class)
        ->arg('$operatorHttpClient', service('http_client.transport'));

    $services->set(LinkDestinationGuard::class)
        ->bind('int $rateLimit', '%env(int:RATE_LIMIT_WEBHOOK)%');

    $services->set('app.operator_mqtt_target', MqttTarget::class)
        ->factory([MqttTarget::class, 'forOperator'])
        ->args([
            '%env(string:ADMIN_MQTT_HOST)%',
            '%env(int:ADMIN_MQTT_PORT)%',
            '%env(string:ADMIN_MQTT_USERNAME)%',
            '%env(string:ADMIN_MQTT_PASSWORD)%',
            '%env(bool:ADMIN_MQTT_TLS)%',
            '%env(string:ADMIN_MQTT_TLS_CA_FILE)%',
            '%env(string:ADMIN_MQTT_TOPIC_PREFIX)%',
            '%env(int:ADMIN_MQTT_QOS)%',
            '%env(bool:ADMIN_MQTT_RETAIN)%'
        ]);

    $services->set(MqttPublisher::class)
        ->bind('bool $isEnabled', '%env(bool:ADMIN_MQTT_ENABLED)%');

    $services->set(LinkEventDeliveryHandler::class)
        ->bind('string $operatorUrl', '%env(string:ADMIN_WEBHOOK_URL)%')
        ->bind('string $operatorSecret', '%env(string:ADMIN_WEBHOOK_SECRET)%')
        ->bind(MqttTarget::class . ' $operatorTarget', service('app.operator_mqtt_target'));

    $services->set(EncryptedMessageSerializer::class)
        ->bind('string $encryptionKey', '%app.encryption_key%');

    $services->set(AdminApiKeyListener::class)
        ->bind('string $adminApiKey', '%env(string:ADMIN_API_KEY)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 128]);

    $services->set(AccessKeyListener::class)
        ->bind('bool $isPrivateApi', '%app.private_api%')
        ->bind('string $privateApiKey', '%env(string:PRIVATE_API_KEY)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 128]);

    $services->set(CaptchaVerifier::class)
        ->bind('bool $isEnabled', '%app.captcha_enabled%')
        ->bind('string $hmacKey', '%app.captcha_hmac%')
        ->arg('$lockFactory', service('lock.captcha.factory'));

    $services->set('monolog.formatter.raven_line', LineFormatter::class)
        ->args([
            "[%%datetime%%][%%channel%%][%%level_name%%] - %%message%% - %%context%% - %%extra%%\n",
            'Y-m-d H:i:s.v P',
            true,
            true
        ]);

    $services->set(Deployment::class)
        ->args(['%env(string:ENVIRONMENT)%', '%env(string:VERSION)%']);

    $services->set(ServerIndexResponder::class)
        ->bind('string $version', '%env(string:VERSION)%');

    $services->set(ExceptionListener::class)
        ->tag('kernel.event_listener');

    $services->set(OriginListener::class)
        ->bind('bool $isPrivateApi', '%env(bool:PRIVATE_API)%')
        ->bind('array $allowedOrigins', '%env(csv:PRIVATE_API_ALLOWED_ORIGINS)%')
        ->bind('string $apiKey', '%env(string:PRIVATE_API_KEY)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 24])
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse']);

    $services->set(LinkPasswordGuard::class)
        ->arg('$clientLimiter', service('limiter.link_password_client'))
        ->arg('$linkLimiter', service('limiter.link_password'));

    $services->set(AdminRouteListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 20]);

    if ($container->env() === 'test') {
        $services->set(HttpClientResponseFactory::class)->public();
        $services->set(DNSGetRecordWrapper::class, DnsRecordResolver::class);
        $services->set(MqttClientFactory::class, MqttClientSpyFactory::class)->public();
        $services->set(MessengerWorkerRunner::class)
            ->public()
            ->arg('$transport', service('messenger.transport.async'));

        // SQLite leaves the foreign keys unchecked unless asked: without this
        //  middleware, the `ON DELETE CASCADE` of PostgreSQL goes untested.
        //  Its priority wraps the driver first, so the SQL log never sees its PRAGMA.
        $services->set(EnableForeignKeys::class)->tag('doctrine.middleware', ['priority' => 10]);
    } else {
        $services->set(DNSGetRecordWrapper::class);

        // Shortened URLs are typed by users: checking them must never reach
        //  a service of the private network. Autoconfiguration stays off: it
        //  would call the deprecated `setLogger()`, while the decorated client
        //  already has its logger.
        $services->set(NoPrivateNetworkHttpClient::class)
            ->autoconfigure(false)
            ->decorate('http_client')
            ->args([service('.inner')]);
    }

    if ($container->env() === 'prod') {
        $services->set(LimiterListener::class)
            ->bind('bool $isRateLimitEnabled', '%env(bool:RATE_LIMIT_ENABLED)%')
            ->bind('array $enabledLocales', '%kernel.enabled_locales%')
            ->tag('kernel.event_listener', ['priority' => 64]);
    }
};
