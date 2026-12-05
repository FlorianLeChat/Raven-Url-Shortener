<?php

declare(strict_types=1);

namespace App\Infrastructure\Exception;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * 400 error raised when the data received by the API breaks a constraint.
 * Its violations are added to the JSON error body by ExceptionListener.
 */
final class DataValidationException extends HttpException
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

    /**
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $violations;

    /**
     * @param array<string, array<int, array<string, mixed>>> $violations Violations by field,
     *  each one with its `code`, the rejected `value` and its `message`.
     */
    public function __construct(array $violations)
    {
        parent::__construct(Response::HTTP_BAD_REQUEST, 'An error occurred during data validation.');

        $this->violations = $violations;
    }

    /**
     * Throws the violations found by the Symfony validator, grouped by property, when there is at least one.
     * @throws self
     */
    public static function throwOnViolations(ConstraintViolationListInterface $violations): void
    {
        $errors = [];

        foreach ($violations as $violation) {
            $errors[$violation->getPropertyPath()][] = [
                'code' => $violation->getConstraint()?->getErrorName($violation->getCode() ?? '') ?? '',
                'value' => $violation->getInvalidValue(),
                'message' => $violation->getMessage()
            ];
        }

        if (!empty($errors)) {
            throw new self($errors);
        }
    }

    /**
     * Builds the error of a request body the serializer or the constraints of its object refused
     *  (see `#[MapRequestPayload]`), with the field names of the other errors: an option is named without
     *  its `options.` prefix, and a list without the index of its item. A value of the wrong type, which no
     *  constraint reports, gets the code of the Symfony `Type` constraint.
     */
    public static function fromPayloadViolations(ConstraintViolationListInterface $violations): self
    {
        $errors = [];

        foreach ($violations as $violation) {
            $field = (string) preg_replace(self::PAYLOAD_PATH_PATTERN, '', $violation->getPropertyPath());
            $constraint = $violation->getConstraint();

            $errors[$field][] = [
                'code' => $constraint?->getErrorName($violation->getCode() ?? '') ?? self::INVALID_TYPE_CODE,
                'value' => $violation->getInvalidValue(),
                'message' => $violation->getMessage()
            ];
        }

        return new self($errors);
    }

    /**
     * Violations by field, as given to the constructor.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getViolations(): array
    {
        return $this->violations;
    }
}
