<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use App\Action\ServerIndexAction;
use App\Tests\Mock\DnsRecordResolver;
use App\Infrastructure\Mailer\EmailRenderer;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Security\CaptchaVerifier;
use App\Infrastructure\Mailer\ReportReviewMailer;
use App\Infrastructure\Command\UserReportSummary;
use App\Infrastructure\EventListener\OriginListener;
use App\Infrastructure\EventListener\LimiterListener;
use App\Infrastructure\EventListener\AccessKeyListener;
use App\Infrastructure\EventListener\ExceptionListener;
use App\Infrastructure\EventListener\AdminRouteListener;
use App\Infrastructure\EventListener\AdminApiKeyListener;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;

/**
 * @see https://symfony.com/doc/current/service_container.html
 */
return static function (ContainerConfigurator $container): void {
    $container->parameters()
        ->set('app.private_api', '%env(bool:PRIVATE_API)%')
        ->set('app.captcha_enabled', '%env(bool:CAPTCHA_ENABLED)%')
        ->set('app.captcha_hmac', '%env(string:CAPTCHA_HMAC)%');

    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    $excludes = [];

    if ($container->env() === 'prod') {
        $excludes[] = '../src/Infrastructure/Fixture';
    }

    $services->load('App\\', '../src/')
        ->exclude($excludes);

    $services->set(UserReportSummary::class)
        ->bind('bool $isSmtpEnabled', '%env(bool:SMTP_ENABLED)%')
        ->bind('string $smtpUsername', '%env(string:SMTP_USERNAME)%')
        ->bind('string $locale', '%kernel.default_locale%')
        ->tag('console.command');

    $services->set(EmailRenderer::class)
        ->bind('string $logoPath', '%kernel.project_dir%/templates/emails/images/raven.png')
        ->bind('string $siteUrl', '%env(string:FRONTEND_URL)%');

    $services->set(ReportReviewMailer::class)
        ->bind('bool $isSmtpEnabled', '%env(bool:SMTP_ENABLED)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.terminate', 'method' => 'sendQueuedOutcomes'])
        ->tag('kernel.event_listener', ['event' => 'console.terminate', 'method' => 'sendQueuedOutcomes']);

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

    $services->set(ServerIndexAction::class)
        ->bind('string $version', '%env(string:VERSION)%');

    $services->set(ExceptionListener::class)
        ->tag('kernel.event_listener');

    $services->set(OriginListener::class)
        ->bind('bool $isPrivateApi', '%env(bool:PRIVATE_API)%')
        ->bind('array $allowedOrigins', '%env(csv:PRIVATE_API_ALLOWED_ORIGINS)%')
        ->bind('string $apiKey', '%env(string:PRIVATE_API_KEY)%')
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 24])
        ->tag('kernel.event_listener', ['event' => 'kernel.response', 'method' => 'onKernelResponse']);

    $services->set(AdminRouteListener::class)
        ->tag('kernel.event_listener', ['event' => 'kernel.request', 'method' => 'onKernelRequest', 'priority' => 20]);

    if ($container->env() === 'test') {
        $services->set(HttpClientResponseFactory::class);
        $services->set(DNSGetRecordWrapper::class, DnsRecordResolver::class);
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
