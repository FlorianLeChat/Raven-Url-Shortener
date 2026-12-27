<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use App\Domain\Shared\Caller;
use Psr\Cache\InvalidArgumentException;
use App\Infrastructure\Security\AccessKeyCache;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Recognizes an administrator API key, an active access key granting `admin`, in the `Authorization: Bearer <key>`
 *  header and marks the request with the `IS_ADMIN` attribute, read by the other checks instead of the key:
 *  the administrator skips the private API key, the rate limiter and the CAPTCHA, reads any link without
 *  its password, manages any link without its API key, and reviews the reports.
 * The key is read through AccessKeyCache, as the access keys of AccessKeyListener are, so an administrator request
 *  costs no database query; a link API key, sent in the same header, misses the cache and costs one indexed lookup.
 * It runs on `kernel.request` before the rate limiter (see `config/services.php`).
 */
final readonly class AdminApiKeyListener
{
    public const string IS_ADMIN = '_admin';

    public function __construct(private AccessKeyCache $accessKeyCache)
    {
    }

    /**
     * Looks the bearer token up among the active access keys and tells whether it grants `admin`.
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a hash.
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $authorization = $request->headers->get('Authorization') ?? '';
        $headerApiKey = Caller::readCredential($authorization, Caller::BEARER_SCHEME);
        $accessKey = $headerApiKey !== '' ? $this->accessKeyCache->findActive($headerApiKey) : null;
        $capabilities = $accessKey->capabilities ?? [];

        if ($accessKey !== null) {
            AssistantToolScope::restrict($request, $accessKey);
        }

        $request->attributes->set(self::IS_ADMIN, in_array(AccessKeyCapability::Admin->value, $capabilities, true));
    }
}
