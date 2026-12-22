<?php

declare(strict_types=1);

namespace App\Infrastructure\Validator;

use App\Domain\Link\Entity\LinkMqttBroker;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks the port of the broker of a link against the settings of the instance, read at each validation, for the
 *  AllowedBrokerPort constraint.
 *
 * @author Claude
 */
final class AllowedBrokerPortValidator extends ConstraintValidator
{
    public function __construct(private readonly InstanceSettingsRepository $settings)
    {
    }

    /**
     * Adds a violation when the instance refuses the port of the broker. An empty address is left to the NotBlank
     *  constraint.
     *
     * @throws UnexpectedTypeException When the constraint is not an AllowedBrokerPort.
     * @throws UnexpectedValueException When the constraint is not on a LinkMqttBroker.
     *
     * @author Claude
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof AllowedBrokerPort) {
            throw new UnexpectedTypeException($constraint, AllowedBrokerPort::class);
        }

        $broker = $this->context->getObject();

        if (!$broker instanceof LinkMqttBroker) {
            throw new UnexpectedValueException($broker, LinkMqttBroker::class);
        }

        if ($value === null || $value === '' || $this->settings->get()->links->allowsBrokerPort($broker->getPort())) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setCode(AllowedBrokerPort::PORT_ERROR)
            ->addViolation();
    }
}
