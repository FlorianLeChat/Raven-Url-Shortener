<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use App\Domain\AccessKey\Enum\AccessKeyCapability;

/**
 * Who sends the request, as the domain needs to know it: an administrator, the capabilities of their access key,
 *  the credential they present for the resource (the API key or the password of a link) and their language.
 * Built from the request for each call (see CallerValueResolver); the default values describe an anonymous caller
 *  presenting nothing.
 */
final readonly class Caller
{
    /**
     * Scheme of an API key in the `Authorization` header.
     *
     * @author Claude
     */
    public const string BEARER_SCHEME = 'Bearer ';

    /**
     * Scheme of the password of a link in the `Authorization` header.
     *
     * @author Claude
     */
    private const string PASSWORD_SCHEME = 'Password ';

    /**
     * @param list<string> $capabilities Values of the AccessKeyCapability cases the access key of the caller grants.
     * @param string $authorization Credential presented for the resource, with its scheme: `Bearer <key>`
     *  or `Password <password>`, empty when none is.
     * @param string $locale Language of the caller, two letters.
     */
    public function __construct(
        public bool $isAdmin = false,
        public array $capabilities = [],
        public string $authorization = '',
        public string $locale = 'en'
    ) {
    }

    /**
     * Tells whether the access key of the caller grants the capability.
     */
    public function hasCapability(AccessKeyCapability $capability): bool
    {
        return in_array($capability->value, $this->capabilities, true);
    }

    /**
     * Tells whether the caller presents a credential for the resource.
     */
    public function hasCredential(): bool
    {
        return !empty($this->authorization);
    }

    /**
     * Reads the credential of an `Authorization` value sent with the scheme, which only its start may name: a
     *  credential holding the name of a scheme stays whole, and another scheme gives an empty credential, which
     *  matches nothing.
     *
     * @author Claude
     */
    public static function readCredential(string $authorization, string $scheme): string
    {
        return str_starts_with($authorization, $scheme) ? substr($authorization, strlen($scheme)) : '';
    }

    /**
     * API key presented as `Bearer <key>`, empty under another scheme.
     *
     * @author Claude
     */
    public function getApiKey(): string
    {
        return self::readCredential($this->authorization, self::BEARER_SCHEME);
    }

    /**
     * Password presented as `Password <password>`, empty under another scheme.
     *
     * @author Claude
     */
    public function getPassword(): string
    {
        return self::readCredential($this->authorization, self::PASSWORD_SCHEME);
    }

    /**
     * Tells whether the credential is a password.
     */
    public function presentsPassword(): bool
    {
        return str_starts_with($this->authorization, self::PASSWORD_SCHEME);
    }
}
