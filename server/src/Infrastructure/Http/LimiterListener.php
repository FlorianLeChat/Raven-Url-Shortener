<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use App\Infrastructure\Logging\LogPrivacy;
use App\Infrastructure\Security\ClientKey;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Limits the number of API requests per client, with separate limits for reads and writes.
 *  A client is an IPv4 address or an IPv6 /64 prefix (see ClientKey).
 * In production, the limits count in Valkey and in the database, which takes over when Valkey is down (see
 *  `config/packages/cache.php`). They fail open: when neither can be reached, the cache reads an empty window and logs a
 *  `warning` on the `cache` channel, so the request passes.
 * Only registered in the production environment (see `config/services.php`).
 *
 * @see https://symfony.com/doc/current/rate_limiter.html#rate-limiting-in-action
 * @see https://symfony.com/doc/current/event_dispatcher.html#creating-an-event-listener
 *
 * @author Florian Trayon
 */
final readonly class LimiterListener
{
    /**
     * @param string[] $enabledLocales Locales the error message can be translated into.
     *
     * @author Florian Trayon
     */
    public function __construct(
        private array $enabledLocales,
        private LoggerInterface $logger,
        private RateLimiterFactoryInterface $readApiLimiter,
        private RateLimiterFactoryInterface $writeApiLimiter,
        protected TranslatorInterface $translator,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Picks the write limiter for `POST`, `PUT`, `PATCH` and `DELETE`, the read limiter otherwise.
     *
     * @author Florian Trayon
     */
    private function createLimiterFromRequest(Request $request): RateLimiterFactoryInterface
    {
        $method = $request->getMethod();
        $isWriteMethod = $method === 'POST' || $method === 'PUT' || $method === 'PATCH' || $method === 'DELETE';

        $this->logger->debug('{method} API request from {ip}', [
            'method' => $isWriteMethod ? 'Write' : 'Read',
            'ip' => LogPrivacy::describeAddress($request)
        ]);

        return $isWriteMethod ? $this->writeApiLimiter : $this->readApiLimiter;
    }

    /**
     * Says how long to wait before the next request, in seconds up to a minute, then in minutes rounded up.
     *
     * @author Claude
     */
    private function getErrorMessage(Request $request, int $retryAfter): string
    {
        $isInSeconds = $retryAfter <= 60;
        $key = $isInSeconds ? 'too_many_requests_seconds' : 'too_many_requests_minutes';
        $count = $isInSeconds ? $retryAfter : (int) ceil($retryAfter / 60);
        $locale = $request->getPreferredLanguage($this->enabledLocales);

        return $this->translator->trans($key, ['%count%' => $count], 'http', $locale);
    }

    /**
     * Consumes a token for the client (see ClientKey). The logs follow LogPrivacy.
     * @throws TooManyRequestsHttpException When the limit is reached, with the `X-RVN-RateLimit-*` headers.
     *
     * @author Florian Trayon
     */
    private function consumeLimiter(Request $request, RateLimiterFactoryInterface $limiter): void
    {
        $ipAddress = LogPrivacy::describeAddress($request);

        $limit = $limiter->create(ClientKey::fromRequest($request))->consume();
        $isRateLimited = !$limit->isAccepted();

        if ($isRateLimited) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            $errorMessage = $this->getErrorMessage($request, $retryAfter);

            $this->logger->warning('Rate limit exceeded for {ip}', ['ip' => $ipAddress]);

            throw new TooManyRequestsHttpException($retryAfter, $errorMessage, headers: [
                'X-RVN-RateLimit-Reset' => $limit->getRetryAfter()->getTimestamp(),
                'X-RVN-RateLimit-Limit' => $limit->getLimit(),
                'X-RVN-RateLimit-Remaining' => $limit->getRemainingTokens()
            ]);
        }

        $this->logger->debug('Rate limit for {ip} is {remaining}/{limit}', [
            'ip' => $ipAddress,
            'limit' => $limit->getLimit(),
            'remaining' => $limit->getRemainingTokens()
        ]);
    }

    /**
     * Checks the limit of every request while the administrator keeps the rate limits on (see RateLimitSettings),
     *  except the administrator ones (see AdminApiKeyListener) and those of an access key granting the
     *  `rate_limit_bypass` capability (see AccessKeyListener). The limits themselves are read by the factories
     *  (see SettingsRateLimiterFactory). The sub-request of a tool is counted with the request calling it (see
     *  McpToolCaller).
     *
     * @author Florian Trayon
     */
    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);
        $isBypassed = AccessKeyListener::hasCapability($request, AccessKeyCapability::RateLimitBypass);

        if (!$event->isMainRequest() || $isAdmin || $isBypassed || !$this->settings->get()->rateLimits->enabled) {
            return;
        }

        $limiter = $this->createLimiterFromRequest($request);

        $this->consumeLimiter($request, $limiter);
    }
}
