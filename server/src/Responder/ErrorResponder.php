<?php

declare(strict_types=1);

namespace App\Responder;

use Throwable;
use App\Domain\Shared\Violation;
use App\Domain\Shared\DomainException;
use App\Domain\Shared\ValidationFailed;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Contracts\Translation\TranslatorInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Turns an exception into the JSON error body of the API: `code`, `message`, the `errors` of a validation failure
 *  by field, and the `requestId` of the request so a caller can quote it.
 * A domain exception gets the status and headers of DomainExceptionMapper and its message translated in the locale
 *  of the request; an HTTP exception keeps its own. Any other exception is a server error: the client gets
 *  a generic message, since the one of the exception can disclose internals (SQL, paths, PHP errors); logging it
 *  is left to ExceptionListener (see isServerError()).
 * A refused value is repeated in the body even when it is not valid UTF-8, its invalid bytes substituted (see
 *  createResponse()).
 * A new response is built for each exception, so the headers of one error never leak into the next one
 *  in worker mode.
 */
final readonly class ErrorResponder
{
    /**
     * Parts of a property path of a request body left out of the field name: the `options.` prefix
     *  and the index of a list item.
     */
    private const string PAYLOAD_PATH_PATTERN = '/^options\.|\[\d+\]$/';

    /**
     * Code of a value whose type the serializer refused.
     */
    private const string INVALID_TYPE_CODE = 'INVALID_TYPE_ERROR';

    public function __construct(
        private TranslatorInterface $translator,
        private DomainExceptionMapper $mapper
    ) {
    }

    /**
     * Encodes the error body, each invalid UTF-8 byte written as the replacement character: a form body can hold some,
     *  and an encoding failure here would leave the exception without a response.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $headers
     *
     * @author Claude
     */
    private static function createResponse(array $data, int $statusCode, array $headers = []): JsonResponse
    {
        $response = new JsonResponse(null, $statusCode, $headers);
        $response->setEncodingOptions($response->getEncodingOptions() | JSON_INVALID_UTF8_SUBSTITUTE);

        return $response->setData($data);
    }

    /**
     * Builds the error of a request body the serializer or the constraints of its object refused
     *  (see `#[MapRequestPayload]`), with the field names of the other errors: an option is named without
     *  its `options.` prefix, and a list without the index of its item. A value of the wrong type, which no
     *  constraint reports, gets the code of the Symfony `Type` constraint.
     */
    private static function fromPayloadViolations(ConstraintViolationListInterface $violations): ValidationFailed
    {
        $errors = [];

        foreach ($violations as $violation) {
            $field = (string) preg_replace(self::PAYLOAD_PATH_PATTERN, '', $violation->getPropertyPath());
            $constraint = $violation->getConstraint();

            $errors[$field][] = new Violation(
                $constraint?->getErrorName($violation->getCode() ?? '') ?? self::INVALID_TYPE_CODE,
                $violation->getInvalidValue(),
                (string) $violation->getMessage()
            );
        }

        return new ValidationFailed($errors);
    }

    /**
     * Writes the violations of a validation failure as the `errors` of the body, each one with its `code`,
     *  the rejected `value` and its translated `message`.
     *
     * @return array<string, list<array{code: string, value: mixed, message: string}>>
     */
    private function normalizeViolations(ValidationFailed $exception): array
    {
        return array_map(fn (array $violations): array => array_map(fn (Violation $violation): array => [
            'code' => $violation->code,
            'value' => $violation->value,
            'message' => MessageTranslator::translate($this->translator, $violation->message)
        ], $violations), $exception->violations);
    }

    /**
     * Answers the status and the headers DomainExceptionMapper gives the case, with its translated message
     *  and the violations of a ValidationFailed.
     */
    private function respondToDomainException(DomainException $exception, ?string $requestId): JsonResponse
    {
        $data = [
            'code' => $this->mapper->getStatusCode($exception),
            'message' => MessageTranslator::translate($this->translator, $exception->toMessage())
        ];

        if ($exception instanceof ValidationFailed) {
            $data['errors'] = $this->normalizeViolations($exception);
        }

        $data['requestId'] = $requestId;

        return self::createResponse($data, $data['code'], $this->mapper->getHeaders($exception));
    }

    /**
     * Answers the status and the headers of the HTTP exception.
     * A 404 gets a generic message: the ones of the router and the entity resolver disclose class names.
     * A 415, a body sent without a supported `Content-Type`, gets a translated one.
     */
    private function respondToHttpException(HttpExceptionInterface $exception, ?string $requestId): JsonResponse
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
            'message' => $message,
            'requestId' => $requestId
        ];

        $response = self::createResponse($data, $exception->getStatusCode(), $exception->getHeaders());
        $response->headers->set('Content-Type', 'application/json');

        return $response;
    }

    /**
     * Answers a 500 error with a generic message.
     */
    private function respondToInternalException(?string $requestId): JsonResponse
    {
        $data = [
            'code' => Response::HTTP_INTERNAL_SERVER_ERROR,
            'message' => $this->translator->trans('internal_server_error', domain: 'http'),
            'requestId' => $requestId
        ];

        return self::createResponse($data, Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    /**
     * Tells whether the exception is a server error: neither a domain exception nor an HTTP exception, it answers
     *  a 500 with a generic message.
     */
    public static function isServerError(Throwable $exception): bool
    {
        return !$exception instanceof DomainException && !$exception instanceof HttpExceptionInterface;
    }

    /**
     * Builds the error response of the exception thrown while handling the request, the request identifier
     *  copied into the body.
     * A request body refused by `#[MapRequestPayload]` answers the same error body as the other violations.
     */
    public function respond(Throwable $exception, ?string $requestId): JsonResponse
    {
        $previous = $exception->getPrevious();

        if ($exception instanceof HttpException && $previous instanceof ValidationFailedException) {
            $exception = self::fromPayloadViolations($previous->getViolations());
        }

        return match (true) {
            $exception instanceof DomainException => $this->respondToDomainException($exception, $requestId),
            $exception instanceof HttpExceptionInterface => $this->respondToHttpException($exception, $requestId),
            default => $this->respondToInternalException($requestId)
        };
    }
}
