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
     * API key presented as `Bearer <key>`.
     */
    public function getApiKey(): string
    {
        return str_replace('Bearer ', '', $this->authorization);
    }

    /**
     * Password presented as `Password <password>`.
     */
    public function getPassword(): string
    {
        return str_replace('Password ', '', $this->authorization);
    }

    /**
     * Tells whether the credential is a password.
     */
    public function presentsPassword(): bool
    {
        return str_starts_with($this->authorization, 'Password ');
    }
}
