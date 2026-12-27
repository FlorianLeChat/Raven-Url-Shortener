<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Cache\InvalidArgumentException;
use App\Infrastructure\Logging\Credential;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Security\AccessKeyCache;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Recognizes an active access key in the `X-RVN-Api-Key` header and marks the request with its capabilities
 *  in the `CAPABILITIES` attribute, read by the checks they relax: OriginListener (private API), LimiterListener,
 *  CaptchaVerifier and the link services (trusted links). A key granting `private_api` also gives its browser
 *  origins in the `ALLOWED_ORIGINS` attribute, read by OriginListener.
 * A preflight request never carries the key: on a private API, its origin goes in `ALLOWED_ORIGINS` when
 *  an active key granting `private_api` declares it, so the browser may send the request carrying the key.
 * The private API key (see PrivateApiSettings) is left to OriginListener without any lookup: the front-end sends it
 *  with every request. The other keys are read through AccessKeyCache. An unknown, expired or revoked key sets
 *  no attribute: OriginListener refuses it once the rate limiter has counted the request, so guessing keys
 *  stays limited.
 * The outcome of an access key is recorded for the logs (see Credential), with the identifier of the key.
 * It runs on `kernel.request` before the rate limiter (see `config/services.php`).
 */
final readonly class AccessKeyListener
{
    public const string CAPABILITIES = '_access_key_capabilities';
    public const string ALLOWED_ORIGINS = '_access_key_origins';
    public const string API_KEY_HEADER = 'X-RVN-Api-Key';

    public function __construct(
        private AccessKeyCache $accessKeyCache,
        private InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Tells whether the request carries an active access key granting the capability.
     */
    public static function hasCapability(Request $request, AccessKeyCapability $capability): bool
    {
        $capabilities = $request->attributes->get(self::CAPABILITIES, []);

        return is_array($capabilities) && in_array($capability->value, $capabilities, true);
    }

    /**
     * Browser origins the access key of the request allows on a private API.
     *
     * @return string[]
     */
    public static function getAllowedOrigins(Request $request): array
    {
        $origins = $request->attributes->get(self::ALLOWED_ORIGINS, []);

        return is_array($origins) ? array_filter($origins, 'is_string') : [];
    }

    /**
     * Allows the origin of a preflight request on a private API when an active key declares it.
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a constant.
     */
    private function allowDeclaredOrigin(Request $request): void
    {
        $headerOrigin = $request->headers->get('Origin') ?? '';
        $isCheckedOrigin = $headerOrigin !== '' && $this->settings->get()->privateApi->enabled;

        if ($isCheckedOrigin && $this->accessKeyCache->isDeclaredOrigin($headerOrigin)) {
            $request->attributes->set(self::ALLOWED_ORIGINS, [$headerOrigin]);
        }
    }

    /**
     * Looks the key up and records the capabilities of an active one, or checks the origin of a preflight request.
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a hash.
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $headerApiKey = $request->headers->get(self::API_KEY_HEADER) ?? '';
        $privateApiKey = $headerApiKey === '' ? '' : $this->settings->get()->privateApi->key ?? '';
        $isPrivateApiKey = $privateApiKey !== '' && hash_equals($privateApiKey, $headerApiKey);

        if ($event->isMainRequest() && $request->getMethod() === 'OPTIONS') {
            $this->allowDeclaredOrigin($request);
        }

        if ($headerApiKey === '' || $isPrivateApiKey || !$event->isMainRequest()) {
            return;
        }

        $accessKey = $this->accessKeyCache->findActive($headerApiKey);

        Credential::record($request, Credential::ACCESS_KEY, $accessKey !== null, $accessKey?->id);

        if ($accessKey === null) {
            return;
        }

        $request->attributes->set(self::CAPABILITIES, $accessKey->capabilities);
        AssistantToolScope::restrict($request, $accessKey);

        if (in_array(AccessKeyCapability::PrivateApi->value, $accessKey->capabilities, true)) {
            $request->attributes->set(self::ALLOWED_ORIGINS, $accessKey->allowedOrigins);
        }
    }
}
