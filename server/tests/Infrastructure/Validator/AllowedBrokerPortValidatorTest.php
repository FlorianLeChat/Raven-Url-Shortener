<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Validator;

use App\Infrastructure\Validator\AllowedBrokerPort;
use Symfony\Component\Validator\Constraints\NotBlank;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use App\Infrastructure\Validator\AllowedBrokerPortValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Tests of the AllowedBrokerPort constraint, called without the API: the uses no request can reach.
 *
 * @extends ConstraintValidatorTestCase<AllowedBrokerPortValidator>
 *
 * @author Claude
 */
final class AllowedBrokerPortValidatorTest extends ConstraintValidatorTestCase
{
    protected function createValidator(): AllowedBrokerPortValidator
    {
        return new AllowedBrokerPortValidator(new InMemoryInstanceSettingsRepository());
    }

    public function testWrongConstraint(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('mqtts://broker.example.com', new NotBlank());
    }

    public function testOutsideBroker(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate('mqtts://broker.example.com', new AllowedBrokerPort());
    }
}
