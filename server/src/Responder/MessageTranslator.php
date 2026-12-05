<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Message;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Translates the messages of the domain, which carries keys and never translates: the API error bodies
 *  and the console commands show the same text.
 */
final class MessageTranslator
{
    /**
     * Text of the message in the locale of the translator. A text the Symfony validator already translated
     *  is returned as it is.
     */
    public static function translate(TranslatorInterface $translator, Message|string $message): string
    {
        if (is_string($message)) {
            return $message;
        }

        return $translator->trans($message->key, $message->parameters, $message->domain);
    }
}
