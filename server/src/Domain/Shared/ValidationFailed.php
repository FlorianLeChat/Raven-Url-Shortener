<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use Symfony\Component\Validator\ConstraintViolationListInterface;

/**
 * Refusal of values breaking a constraint, with every violation grouped by field.
 * The cases that name their own rule (SlugTaken, UnreachableUrl, DestinationVerificationFailed...) extend it,
 *  so they share its error body.
 *
 * @author Florian Trayon
 */
class ValidationFailed extends DomainException
{
    /**
     * Message of every validation error, in English: no translation catalogue holds it.
     */
    public const string MESSAGE = 'An error occurred during data validation.';

    /**
     * @param array<string, list<Violation>> $violations Violations by field.
     *
     * @author Florian Trayon
     */
    public function __construct(public readonly array $violations)
    {
        parent::__construct(self::MESSAGE);
    }

    /**
     * Builds the refusal of a single value.
     */
    public static function single(string $field, string $code, mixed $value, Message|string $message): self
    {
        return new self([$field => [new Violation($code, $value, $message)]]);
    }

    /**
     * Builds the refusal of a value outside the choices of a field, with the translated message of the Symfony `Choice`
     *  constraint.
     *
     * @author Claude
     */
    public static function invalidChoice(string $field, string $value): self
    {
        $message = new Message('The value you selected is not a valid choice.', domain: 'validators');

        return self::single($field, 'NO_SUCH_CHOICE_ERROR', $value, $message);
    }

    /**
     * Throws the violations found by the Symfony validator, grouped by property, when there is at least one.
     *
     * @param array<string, string> $fieldNames Name of the field reporting the violations of a property path,
     *  when the request names it otherwise; any other path is its own field.
     * @throws self
     */
    public static function throwOnViolations(
        ConstraintViolationListInterface $violations,
        array $fieldNames = []
    ): void {
        $errors = [];

        foreach ($violations as $violation) {
            $path = $violation->getPropertyPath();
            $errors[$fieldNames[$path] ?? $path][] = new Violation(
                $violation->getConstraint()?->getErrorName($violation->getCode() ?? '') ?? '',
                $violation->getInvalidValue(),
                (string) $violation->getMessage()
            );
        }

        if (!empty($errors)) {
            throw new self($errors);
        }
    }
}
