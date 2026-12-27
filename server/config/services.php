<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Infrastructure\Deployment;
use App\Infrastructure\Mcp\McpServer;
use App\Responder\InstanceResponder;
use App\Tests\Mock\DnsRecordResolver;
use App\Responder\ServerIndexResponder;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Tests\Mock\MessengerWorkerRunner;
use App\Infrastructure\Security\RateLimit;
use App\Infrastructure\Http\OriginListener;
use App\Infrastructure\Mailer\EmailRenderer;
use App\Infrastructure\Http\LimiterListener;
use App\Infrastructure\Logging\LoggedRequest;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Http\AccessKeyListener;
use App\Infrastructure\Http\ExceptionListener;
use App\Infrastructure\Messaging\WebhookSender;
use App\Infrastructure\Http\AdminRouteListener;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Infrastructure\Logging\LogLineFormatter;
use App\Infrastructure\Mailer\ReportReviewMailer;
use App\Infrastructure\Mailer\ReminderEmailMailer;
use App\Infrastructure\Security\LinkPasswordGuard;
use App\Infrastructure\Messaging\MqttClientFactory;
use App\Infrastructure\Messaging\LinkEventNotifier;
use App\Infrastructure\Security\CaptchaDifficulty;
use App\Infrastructure\Security\ClientVisitLimiter;
use App\Infrastructure\Security\ClientReportLimiter;
use App\Infrastructure\Security\DailySiteLinkLimiter;
use App\Infrastructure\Security\ClientDailyReportLimiter;
use App\Infrastructure\Security\ClientOutboundCheckLimiter;
use App\Infrastructure\Console\Command\StatusCommand;
use App\Infrastructure\Http\CachedThreatCheckCircuit;
use App\Infrastructure\Console\Command\LinkThreatScan;
use App\Infrastructure\Messaging\LinkDestinationGuard;
use App\Infrastructure\Mailer\SettingsTransportFactory;
use App\Infrastructure\Security\RateLimiterLockFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use App\Infrastructure\Mailer\ReminderConfirmationBatch;
use App\Infrastructure\Console\Command\UserReportSummary;
use App\Infrastructure\Security\ClientThreatCheckLimiter;
use App\Infrastructure\Security\ClientLinkCreationLimiter;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;
use App\Infrastructure\Security\SettingsRateLimiterFactory;
use App\Infrastructure\Console\Command\TrustRequestSummary;
use App\Infrastructure\Messaging\EncryptedMessageSerializer;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Doctrine\DBAL\Driver\AbstractSQLiteDriver\Middleware\EnableForeignKeys;

/**
 * @see https://symfony.com/doc/current/service_container.html
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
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

    $services->set(StatusCommand::class)
        ->arg('$failedTransport', service('messenger.transport.failed'));

    $services->set(UserReportSummary::class)
        ->bind('string $locale', '%kernel.default_locale%')
        ->tag('console.command');

    $services->set(LinkThreatScan::class)
        ->bind('string $locale', '%kernel.default_locale%')
        ->tag('console.command');

    $services->set(TrustRequestSummary::class)
        ->bind('string $locale', '%kernel.default_locale%')
        ->tag('console.command');

    $services->set(EmailRenderer::class)
        ->bind('string $logoPath', '%kernel.project_dir%/templates/emails/images/raven.png');

    $services->set(SettingsTransportFactory::class)
        ->arg('$smtpFactory', service('mailer.transport_factory.smtp'))
        ->tag('mailer.transport_factory');

    $services->set(ReportReviewMailer::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'dispatchQueuedOutcomes'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'dispatchQueuedOutcomes']);

    $services->set(ReminderConfirmationBatch::class)
        ->arg('$confirmationLimiter', service('limiter.reminder_confirmation'));

    $services->set(ReminderEmailMailer::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'dispatchQueuedEmails'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'dispatchQueuedEmails']);

    $services->set(LinkEventNotifier::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'dispatchQueuedEvents'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'dispatchQueuedEvents']);

    $services->set(WebhookSender::class)
        ->arg('$operatorHttpClient', service('http_client.transport'));

    $services->set('app.rate_limiter_storage', CacheStorage::class)
        ->args([service('cache.rate_limiter')]);

    $services->set('app.password_limiter_storage', CacheStorage::class)
        ->args([service('cache.link_password_limiter')]);

    foreach (RateLimit::cases() as $rateLimit) {
        $storage = $rateLimit->isPassword() ? 'app.password_limiter_storage' : 'app.rate_limiter_storage';

        $services->set('limiter.' . $rateLimit->value, SettingsRateLimiterFactory::class)
            ->arg('$rateLimit', $rateLimit)
            ->arg('$storage', service($storage))
            ->arg('$lockFactory', service(RateLimiterLockFactory::class));
    }

    $services->set(LinkDestinationGuard::class)
        ->arg('$linkWebhookLimiter', service('limiter.' . RateLimit::LinkWebhook->value))
        ->arg('$deliveryTimeLimiter', service('limiter.delivery_time'))
        ->arg('$discordLimiter', service('limiter.discord_webhook'));

    $services->set(CachedThreatCheckCircuit::class)
        ->arg('$cache', service('cache.rate_limiter'));

    $services->set(ClientThreatCheckLimiter::class)
        ->arg('$threatCheckLimiter', service('limiter.' . RateLimit::ThreatCheck->value));

    $services->set(ClientLinkCreationLimiter::class)
        ->arg('$linkCreationLimiter', service('limiter.' . RateLimit::LinkCreation->value))
        ->arg('$linkBlockLimiter', service('limiter.' . RateLimit::LinkCreationBlock->value))
        ->arg('$assistantLinkLimiter', service('limiter.' . RateLimit::AssistantLink->value));

    $services->set(ClientReportLimiter::class)
        ->arg('$linkReportLimiter', service('limiter.' . RateLimit::LinkReport->value));

    $services->set(ClientDailyReportLimiter::class)
        ->arg('$dailyReportLimiter', service('limiter.' . RateLimit::ClientReport->value));

    $services->set(ClientOutboundCheckLimiter::class)
        ->arg('$urlLimiter', service('limiter.' . RateLimit::UrlCheck->value))
        ->arg('$urlBlockLimiter', service('limiter.' . RateLimit::UrlCheckBlock->value))
        ->arg('$destinationLimiter', service('limiter.' . RateLimit::DestinationCheck->value))
        ->arg('$destinationBlocks', service('limiter.' . RateLimit::DestinationCheckBlock->value));

    $services->set(DailySiteLinkLimiter::class)
        ->arg('$siteLinkLimiter', service('limiter.' . RateLimit::SiteLink->value))
        ->arg('$clientSiteLimiter', service('limiter.' . RateLimit::ClientSiteLink->value));

    $services->set(CaptchaDifficulty::class)
        ->arg('$creationPaceLimiter', service('limiter.creation_pace'));

    $services->set(ClientVisitLimiter::class)
        ->arg('$linkVisitLimiter', service('limiter.link_visit'));

    $services->set(EncryptedMessageSerializer::class)
        ->bind('string $encryptionKey', '%app.encryption_key%');

    $services->set(AdminApiKeyListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 128]);

    $services->set(AccessKeyListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 128]);

    $services->set(CaptchaVerifier::class)
        ->arg('$lockFactory', service('lock.captcha.factory'));

    $services->set('monolog.formatter.raven_line', LogLineFormatter::class)
        ->args([
            service(LoggedRequest::class),
            "[%%datetime%%][%%channel%%][%%level_name%%] - %%message%% - %%context%% - %%extra%%\n",
            'Y-m-d H:i:s.v P'
        ]);

    $services->set(Deployment::class)
        ->args(['%env(string:ENVIRONMENT)%', '%env(string:VERSION)%']);

    $services->set(ServerIndexResponder::class)
        ->bind('string $version', '%env(string:VERSION)%');

    $services->set(McpServer::class)
        ->bind('string $version', '%env(string:VERSION)%');

    $services->set(InstanceResponder::class)
        ->bind('string $version', '%env(string:VERSION)%');

    $services->set(ExceptionListener::class)
        ->tag('kernel.event_listener');

    $services->set(OriginListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 12])
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse']);

    $services->set(LinkPasswordGuard::class)
        ->arg('$checkLimiter', service('limiter.' . RateLimit::PasswordCheck->value))
        ->arg('$clientLimiter', service('limiter.' . RateLimit::ClientPassword->value))
        ->arg('$linkLimiter', service('limiter.' . RateLimit::LinkPassword->value));

    $services->set(AdminRouteListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 10]);

    if ($container->env() === 'test') {
        $services->set(HttpClientResponseFactory::class)->public();
        $services->set(DNSGetRecordWrapper::class, DnsRecordResolver::class);
        $services->set(MqttClientFactory::class, MqttClientSpyFactory::class)->public();
        $services->set(MessengerWorkerRunner::class)
            ->public()
            ->arg('$emails', service('messenger.transport.emails'))
            ->arg('$deliveries', service('messenger.transport.async'));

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
            ->bind('array $enabledLocales', '%kernel.enabled_locales%')
            ->arg('$readApiLimiter', service('limiter.' . RateLimit::ReadApi->value))
            ->arg('$writeApiLimiter', service('limiter.' . RateLimit::WriteApi->value))
            ->tag('kernel.event_listener', ['priority' => 64]);
    }
};
