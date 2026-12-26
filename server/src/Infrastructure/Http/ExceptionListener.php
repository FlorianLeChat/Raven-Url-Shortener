<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use Psr\Log\LoggerInterface;
use App\Responder\ErrorResponder;
use App\Infrastructure\Logging\LogPrivacy;
use App\Infrastructure\Logging\LogSanitizer;
use App\Infrastructure\Logging\RequestIdentifier;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * Replaces the response of every exception with the JSON error body built by ErrorResponder.
 * RequestLogSubscriber logs every exception; this listener only adds the `critical` record of a server error.
 *
 * @see https://symfony.com/doc/current/controller/error_pages.html#working-with-the-kernel-exception-event
 * @see https://symfony.com/doc/current/event_dispatcher.html#creating-an-event-listener
 *
 * @author Florian Trayon
 */
final readonly class ExceptionListener
{
    public function __construct(
        private ErrorResponder $responder,
        private LoggerInterface $logger
    ) {
    }

    /**
     * Logs a server error as critical, then sets the error response of the event.
     *
     * @author Florian Trayon
     */
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if (ErrorResponder::isServerError($exception)) {
            $masking = LogPrivacy::fromRequest($event->getRequest())->logMasking;

            $this->logger->critical(LogSanitizer::text($exception->getMessage(), $masking), [
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'code' => $exception->getCode()
            ]);
        }

        $requestId = RequestIdentifier::fromRequest($event->getRequest());

        $event->setResponse($this->responder->respond($exception, $requestId));
    }
}
