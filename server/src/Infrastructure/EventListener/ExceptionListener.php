<?php

declare(strict_types=1);

namespace App\Infrastructure\EventListener;

use Throwable;
use Psr\Log\LoggerInterface;
use App\Infrastructure\Logging\LogSanitizer;
use Symfony\Component\HttpFoundation\Response;
use App\Infrastructure\Logging\RequestIdentifier;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Exception\DataValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Turns every exception into the JSON error body of the API, which carries the `requestId` of the request
 *  (see RequestIdentifier) so a caller can quote it. RequestLogSubscriber logs every exception; this listener
 *  only adds the `critical` record of a server error, which sends the email alert in production.
 *
 * @see https://symfony.com/doc/current/controller/error_pages.html#working-with-the-kernel-exception-event
 * @see https://symfony.com/doc/current/event_dispatcher.html#creating-an-event-listener
 */
final readonly class ExceptionListener
{
    public function __construct(
        private LoggerInterface $logger,
        private TranslatorInterface $translator
    ) {
    }

    /**
     * Answers a 500 error for any exception outside HTTP ones, and logs it as critical.
     * The client gets a generic message: the one of the exception can disclose internals (SQL, paths, PHP errors).
     */
    private function handleInternalException(Throwable $exception, ?string $requestId): JsonResponse
    {
        $data = [
            'code' => Response::HTTP_INTERNAL_SERVER_ERROR,
            'message' => $this->translator->trans('internal_server_error', domain: 'http'),
            'requestId' => $requestId
        ];

        $this->logger->critical(LogSanitizer::text($exception->getMessage()), [
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'code' => $exception->getCode()
        ]);

        return new JsonResponse($data, Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Answers the status and the headers of the HTTP exception, with the violations of a DataValidationException.
     * A 404 gets a generic message: the ones of the router and the entity resolver disclose class names.
     * A 415, a body sent without a supported `Content-Type`, gets a translated one.
     */
    private function handleHttpException(HttpExceptionInterface $exception, ?string $requestId): JsonResponse
    {
        $message = match (true) {
            $exception instanceof NotFoundHttpException => $this->translator->trans('not_found', domain: 'http'),
            $exception instanceof UnsupportedMediaTypeHttpException => $this->translator->trans(
                'unsupported_media_type',
                domain: 'http'
            ),
            default => $exception->getMessage()
        };

        $data = [
            'code' => $exception->getStatusCode(),
            'message' => $message
        ];

        if ($exception instanceof DataValidationException) {
            $data['errors'] = $exception->getViolations();
        }

        $data['requestId'] = $requestId;

        $response = new JsonResponse($data, $exception->getStatusCode(), $exception->getHeaders());
        $response->headers->set('Content-Type', 'application/json');

        return $response;
    }

    /**
     * Replaces the response of the event with the JSON error. A new response is built for each event,
     *  so the headers of one error never leak into the next one in worker mode.
     * A request body refused by `#[MapRequestPayload]` answers the same error body as the other violations
     *  (see DataValidationException::fromPayloadViolations()).
     */
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $previous = $exception->getPrevious();

        if ($exception instanceof HttpException && $previous instanceof ValidationFailedException) {
            $exception = DataValidationException::fromPayloadViolations($previous->getViolations());
        }

        $requestId = RequestIdentifier::fromRequest($event->getRequest());
        $response = $exception instanceof HttpException
            ? $this->handleHttpException($exception, $requestId)
            : $this->handleInternalException($exception, $requestId);

        $event->setResponse($response);
    }
}
