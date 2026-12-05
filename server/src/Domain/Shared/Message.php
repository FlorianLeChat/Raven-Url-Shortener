<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Message the domain raises, kept as a translation key, its parameters and its translation domain: whoever
 *  shows it translates it (see MessageTranslator).
 */
final readonly class Message
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public string $key,
        public array $parameters = [],
        public ?string $domain = null
    ) {
    }
}
