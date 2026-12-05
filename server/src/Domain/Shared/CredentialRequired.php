<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Refusal of a request sent without the credential the resource asks for.
 */
abstract class CredentialRequired extends DomainException
{
    /**
     * @param string $scheme Authentication scheme the caller should send the credential with, such as `Bearer`.
     */
    public function __construct(public readonly string $scheme, string $translationKey, string $translationDomain)
    {
        parent::__construct($translationKey, translationDomain: $translationDomain);
    }
}
