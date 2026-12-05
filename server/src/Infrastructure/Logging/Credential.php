<?php

declare(strict_types=1);

namespace App\Infrastructure\Logging;

use Symfony\Component\HttpFoundation\Request;

/**
 * Credential a request presented and whether the API accepted it, recorded in a request attribute by the check
 *  that reads it (AccessKeyListener, OriginListener, BaseLinkService::checkApiKey()) and added to the log records
 *  by CredentialProcessor. The record names the kind of credential and, for an access key, its identifier:
 *  never a key, a hash or a password.
 */
final class Credential
{
    public const string ATTRIBUTE = '_credential';

    public const string ADMIN = 'admin';
    public const string ACCESS_KEY = 'access_key';
    public const string PRIVATE_API_KEY = 'private_api_key';
    public const string LINK_API_KEY = 'link_api_key';

    public const string ACCEPTED = 'accepted';
    public const string REJECTED = 'rejected';

    /**
     * Records the outcome of the credential on the request; a later check replaces an earlier one.
     */
    public static function record(Request $request, string $type, bool $isAccepted, ?string $accessKeyId = null): void
    {
        $request->attributes->set(self::ATTRIBUTE, array_filter([
            'credential' => $type,
            'credential_status' => $isAccepted ? self::ACCEPTED : self::REJECTED,
            'access_key' => $accessKeyId
        ], static fn (?string $value): bool => $value !== null));
    }
}
