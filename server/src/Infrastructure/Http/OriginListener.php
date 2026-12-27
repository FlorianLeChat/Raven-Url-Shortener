<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use App\Responder\DomainExceptionMapper;
use App\Infrastructure\Logging\Credential;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\PrivateApiSettings;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Adds the CORS headers to every response and, for a private API, restricts its access
 *  to the allowed origins (or the local network) sending the private API key in the `X-RVN-Api-Key` header.
 * The `X-RVN-Api-Key` header may instead carry an access key (see AccessKeyListener): one granting the `private_api`
 *  capability replaces the private API key, and accepts the scripts sending no origin and the browser origins
 *  the key declares. Any other value is refused.
 * The `Authorization` header carries the secrets of the routes: the API key or the password of a link,
 *  or the administrator API key. A route reading it declares its secret in the `CREDENTIALS_ROUTE` default;
 *  any other route refuses it, except with the administrator API key, which also skips the private API key
 *  (see AdminApiKeyListener).
 * The private API, its origins and its key are settings of the instance (see PrivateApiSettings), read at each
 *  request so a change of the administrator applies at once.
 * The checks run on `kernel.request`, after the routing and after the locale is read from `Accept-Language`, so
 *  their refusals are translated, and the headers on `kernel.response` (see `config/services.php`).
 *
 * @author Florian Trayon
 */
final readonly class OriginListener
{
    public const string CREDENTIALS_ROUTE = '_credentials';
    public const string LINK_API_KEY = 'link_api_key';
    public const string LINK_PASSWORD = 'link_password';
    public const string ADMIN_API_KEY = 'admin_api_key';

    /**
     * Seconds a browser may reuse the answer of a preflight request, such as the one of each debounced slug check.
     *  It only spares the preflight: the actual response still carries its own `Access-Control-Allow-Origin`, so an
     *  origin the administrator removes is refused at once.
     *
     * @author Claude
     */
    private const int PREFLIGHT_MAX_AGE = 3600;

    /**
     * Headers an MCP client sends from a browser, added to the allowed ones (see McpMessage).
     *
     * @author Claude
     */
    private const string MCP_HEADERS = ', MCP-Protocol-Version, Mcp-Method, Mcp-Name';

    public function __construct(
        private LoggerInterface $logger,
        private TranslatorInterface $translator,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Tells whether the allowed origins start with `*`, which allows every origin. An empty list allows none.
     *
     * @author Claude
     */
    private static function allowsAnyOrigin(PrivateApiSettings $privateApi): bool
    {
        return ($privateApi->allowedOrigins[0] ?? null) === '*';
    }

    /**
     * Tells whether the request comes from the loopback or a private IPv4 range.
     *
     * @author Florian Trayon
     */
    private function isLocalRequest(Request $request): bool
    {
        $ipAddress = $request->getClientIp() ?? '';

        return
            $ipAddress === '127.0.0.1' || $ipAddress === '::1' ||
            preg_match('/^192\.168\./', $ipAddress) ||
            preg_match('/^10\./', $ipAddress) ||
            preg_match('/^172\.(1[6-9]|2\d|3[0-1])\./', $ipAddress);
    }

    /**
     * Tells whether the origin is listed, or whether every origin is allowed by `*`.
     *
     * @author Florian Trayon
     */
    private static function isAllowedOrigin(PrivateApiSettings $privateApi, string $headerOrigin): bool
    {
        return self::allowsAnyOrigin($privateApi) || in_array($headerOrigin, $privateApi->allowedOrigins, true);
    }

    /**
     * Accepts an allowed origin and the local network. An access key granting `private_api` also accepts
     *  a request without origin, as scripts send, and the browser origins the key declares.
     * @throws AccessDeniedHttpException When the origin is not allowed and the request is not local.
     *
     * @author Florian Trayon
     */
    private function checkRequestOrigin(
        PrivateApiSettings $privateApi,
        Request $request,
        string $headerOrigin,
        bool $hasPrivateApiAccess
    ): void {
        $isKeyOrigin = in_array($headerOrigin, AccessKeyListener::getAllowedOrigins($request), true);
        $isAccessKeyOrigin = $hasPrivateApiAccess && ($headerOrigin === '' || $isKeyOrigin);
        $isListedOrigin = self::isAllowedOrigin($privateApi, $headerOrigin);
        $isValidOrigin = $isListedOrigin || $isAccessKeyOrigin || $this->isLocalRequest($request);

        if (!$isValidOrigin) {
            $this->logger->warning('HTTP request from unauthorized origin: {origin}', [
                'origin' => $headerOrigin
            ]);

            throw new AccessDeniedHttpException($this->translator->trans('invalid_origin', domain: 'http'));
        }
    }

    /**
     * Checks the `X-RVN-Api-Key` header: when sent, it must hold the private API key (compared in constant time)
     *  or an access key AccessKeyListener recognized. An API reading a private API key also requires one,
     *  except from an administrator or with an access key granting the `private_api` capability.
     * The log only says whether a key was sent: a refused value can be a mistyped real key. Its context entry is not
     *  named after the API key, since LogSanitizer would mask it. The outcome of the private API key, sent or missing
     *  where required, is recorded for the logs (see Credential).
     * @throws AccessDeniedHttpException When the key is unknown, or missing where required.
     *
     * @author Florian Trayon
     */
    private function checkApiKey(
        PrivateApiSettings $privateApi,
        Request $request,
        bool $isAdmin,
        bool $hasPrivateApiAccess
    ): void {
        $headerApiKey = $request->headers->get(AccessKeyListener::API_KEY_HEADER) ?? '';
        $hasAccessKey = $request->attributes->has(AccessKeyListener::CAPABILITIES);
        $privateApiKey = $privateApi->key ?? '';
        $isApiKeyRead = $privateApi->enabled && $privateApiKey !== '';
        $isPrivateApiKey = $isApiKeyRead && hash_equals($privateApiKey, $headerApiKey);

        $isKnownKey = $headerApiKey === '' || $isPrivateApiKey || $hasAccessKey;
        $isAccessGranted = !$isApiKeyRead || $isAdmin || $isPrivateApiKey || $hasPrivateApiAccess;
        $isMissingKey = $headerApiKey === '' && !$isAccessGranted;

        if ($isPrivateApiKey || $isMissingKey) {
            Credential::record($request, Credential::PRIVATE_API_KEY, $isPrivateApiKey);
        }

        if (!$isKnownKey || !$isAccessGranted) {
            $this->logger->warning('HTTP request with {state} API key', [
                'state' => $headerApiKey !== '' ? 'an invalid' : 'no'
            ]);

            throw new AccessDeniedHttpException($this->translator->trans('invalid_api_key', domain: 'http'));
        }
    }

    /**
     * Allows every origin for a public API. A private API allows its own origins and those of the access key
     *  (see AccessKeyListener), echoed with `Vary: Origin` so no cache serves the header to another origin.
     *  A browser client may read the rotation deadline of an expired API key (see DomainExceptionMapper).
     *
     * @author Florian Trayon
     */
    private function handleCorsHeaders(Request $request, Response $response, string $headerOrigin): void
    {
        $privateApi = $this->settings->get()->privateApi;
        $isKeyOrigin = in_array($headerOrigin, AccessKeyListener::getAllowedOrigins($request), true);

        if (!$privateApi->enabled || self::allowsAnyOrigin($privateApi)) {
            $response->headers->set('Access-Control-Allow-Origin', '*');
        } elseif ($isKeyOrigin || self::isAllowedOrigin($privateApi, $headerOrigin)) {
            $response->headers->set('Access-Control-Allow-Origin', $headerOrigin);
            $response->setVary('Origin', false);
        }

        $allowedHeaders = 'Content-Type, Authorization, ' . AccessKeyListener::API_KEY_HEADER . self::MCP_HEADERS;

        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', $allowedHeaders);
        $response->headers->set('Access-Control-Expose-Headers', DomainExceptionMapper::ROTATION_DEADLINE_HEADER);
        $response->headers->set('Access-Control-Max-Age', (string) self::PREFLIGHT_MAX_AGE);
    }

    /**
     * Adds the CORS headers, including to the error responses, and answers the preflight `OPTIONS` requests
     *  with a 200 status: no route accepts that method, so the router has answered them with a 405 error.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();
        $headerOrigin = $request->headers->get('Origin') ?? '';

        if ($headerOrigin !== '') {
            $this->handleCorsHeaders($request, $response, $headerOrigin);
        }

        if ($request->getMethod() === 'OPTIONS') {
            $response->setStatusCode(200);
        }
    }

    /**
     * Refuses the `Authorization` header on a route without secret, unless it carries the administrator API key:
     *  no check would read it.
     * @throws BadRequestHttpException When the request sends that header.
     */
    private function checkUnreadAuthorization(Request $request, bool $isAdmin): void
    {
        $hasCredentialsRoute = $request->attributes->has(self::CREDENTIALS_ROUTE);
        $hasAuthorization = ($request->headers->get('Authorization') ?? '') !== '';

        if (!$hasCredentialsRoute && !$isAdmin && $hasAuthorization) {
            throw new BadRequestHttpException($this->translator->trans('unexpected_authorization', domain: 'http'));
        }
    }

    /**
     * Restricts a private API before the action runs, so a refused request changes nothing.
     * Preflight `OPTIONS` requests carry no credentials and are left to `onKernelResponse()`.
     * A private API without key is restricted to its origins, without key check.
     * @throws AccessDeniedHttpException When the origin or the API key is refused.
     * @throws BadRequestHttpException When the request sends an `Authorization` header no check reads.
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || $request->getMethod() === 'OPTIONS') {
            return;
        }

        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);
        $hasPrivateApiAccess = AccessKeyListener::hasCapability($request, AccessKeyCapability::PrivateApi);
        $privateApi = $this->settings->get()->privateApi;
        $headerOrigin = $request->headers->get('Origin') ?? '';

        if ($privateApi->enabled) {
            $this->checkRequestOrigin($privateApi, $request, $headerOrigin, $hasPrivateApiAccess);
        }

        $this->checkUnreadAuthorization($request, $isAdmin);
        $this->checkApiKey($privateApi, $request, $isAdmin, $hasPrivateApiAccess);
    }
}
