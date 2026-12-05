<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use RuntimeException;

/**
 * Refusal of a business rule. The domain does not translate: each case carries the key of its message,
 *  its parameters and its translation domain, translated by whoever shows it (ErrorResponder for the API,
 *  the console commands, both through MessageTranslator) in the locale of the caller. The HTTP status of each
 *  case is chosen by DomainExceptionMapper, never here.
 * The message of the exception is the translation key, so a log record names the case without translating it.
 */
abstract class DomainException extends RuntimeException
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        string $translationKey,
        private readonly array $parameters = [],
        private readonly ?string $translationDomain = null
    ) {
        parent::__construct($translationKey);
    }

    /**
     * Message of the case, to translate (see MessageTranslator).
     */
    public function toMessage(): Message
    {
        return new Message($this->getMessage(), $this->parameters, $this->translationDomain);
    }
}
