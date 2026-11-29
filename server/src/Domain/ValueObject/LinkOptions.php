<?php

namespace App\Domain\ValueObject;

use DateTimeImmutable;
use App\Domain\Entity\Link;
use App\Domain\Enum\MaxVisitsAction;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\InputBag;
use App\Infrastructure\Validator\ExpirationDate;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Infrastructure\Exception\DataValidationException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

/**
 * Options a creator sets on a link, read from the `options` object of the request body: password,
 *  expiration date, visit limit and management through an API key. The same object serves JSON and form bodies,
 *  where options are sent as `options[maxVisits]`, so every value is accepted as a string as well.
 * An option left out keeps the value of the link being replaced, or stays off on a new link.
 *  An empty value turns it off.
 */
final readonly class LinkOptions
{
    /**
     * The default values describe a link with every option off.
     * @param string|null $password Plain password, empty to remove it, null to keep the current one.
     */
    public function __construct(
        public ?string $password = null,
        public ?DateTimeImmutable $expiresAt = null,
        public ?int $maxVisits = null,
        public MaxVisitsAction $maxVisitsAction = MaxVisitsAction::Expire,
        public bool $apiManagement = false
    ) {
    }

    /**
     * Builds the violation of a single option, in the format of DataValidationException.
     */
    private static function createViolation(
        string $field,
        string $code,
        string $value,
        string $message
    ): DataValidationException {
        return new DataValidationException([$field => [['code' => $code, 'value' => $value, 'message' => $message]]]);
    }

    /**
     * Reads a visit limit, empty for none. Its range is a constraint of the Link entity.
     * @throws DataValidationException When the value is not an integer.
     */
    public static function parseMaxVisits(string $value, TranslatorInterface $translator): ?int
    {
        if ($value === '') {
            return null;
        }

        $maxVisits = filter_var($value, FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE);

        if ($maxVisits === null) {
            $message = $translator->trans(
                'This value should be of type {{ type }}.',
                ['{{ type }}' => 'int'],
                'validators'
            );

            throw self::createViolation('maxVisits', 'INVALID_TYPE_ERROR', $value, $message);
        }

        return $maxVisits;
    }

    /**
     * @throws DataValidationException When the value names no MaxVisitsAction case.
     */
    private static function parseMaxVisitsAction(string $value, TranslatorInterface $translator): MaxVisitsAction
    {
        $action = MaxVisitsAction::tryFrom($value);

        if ($action === null) {
            $message = $translator->trans('The value you selected is not a valid choice.', domain: 'validators');

            throw self::createViolation('maxVisitsAction', 'NO_SUCH_CHOICE_ERROR', $value, $message);
        }

        return $action;
    }

    /**
     * Reads the options of the request body, falling back on the values of `$link` when it replaces one.
     * API management stays on for a link holding an API key: only an explicit `false` deletes the key.
     * @throws DataValidationException When an option has an invalid format.
     * @throws BadRequestException When `options` is not an object, or one of its values is not a scalar.
     */
    public static function fromRequest(Request $request, TranslatorInterface $translator, ?Link $link = null): self
    {
        $options = new InputBag($request->getPayload()->all('options'));

        $password = $options->has('password') ? $options->getString('password') : null;

        $expiresAt = $options->has('expiresAt')
            ? ExpirationDate::parse($options->getString('expiresAt'), $translator)
            : $link?->expiresAt;

        $maxVisits = $options->has('maxVisits')
            ? self::parseMaxVisits($options->getString('maxVisits'), $translator)
            : $link?->maxVisits;

        $currentAction = $link !== null ? $link->maxVisitsAction : MaxVisitsAction::Expire;
        $maxVisitsAction = $options->has('maxVisitsAction')
            ? self::parseMaxVisitsAction($options->getString('maxVisitsAction'), $translator)
            : $currentAction;

        $apiManagement = $options->getBoolean('apiManagement', $link?->apiKey !== null);

        return new self($password, $expiresAt, $maxVisits, $maxVisitsAction, $apiManagement);
    }
}
