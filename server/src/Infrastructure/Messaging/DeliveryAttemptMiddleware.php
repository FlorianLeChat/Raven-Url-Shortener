<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\HandlerArgumentsStamp;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;

/**
 * Gives the handlers the number of the attempt of the message they handle, `1` for the first one, as an argument
 *  after the message: the retry strategy of the transport counts the retries in the envelope, out of reach
 *  of a handler. A handler that takes no such argument ignores it.
 * It runs after the sending of a queued message, so it only stamps the messages being handled.
 */
final readonly class DeliveryAttemptMiddleware implements MiddlewareInterface
{
    /**
     * Stamps the envelope with the number of its attempt, then hands it to the next middleware.
     */
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $attempt = RedeliveryStamp::getRetryCountFromEnvelope($envelope) + 1;

        return $stack->next()->handle($envelope->with(new HandlerArgumentsStamp([$attempt])), $stack);
    }
}
