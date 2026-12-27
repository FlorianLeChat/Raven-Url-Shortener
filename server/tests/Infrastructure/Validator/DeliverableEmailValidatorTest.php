<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Validator;

use App\Tests\Mock\DnsRecordResolver;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Port\OutboundCheckLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\Email;
use App\Infrastructure\Validator\DeliverableEmail;
use App\Infrastructure\Validator\DeliverableEmailValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Tests of the DeliverableEmail constraint, called without the API: the values no request
 *  can send, and the domains looked up or rejected before any DNS lookup.
 *
 * @extends ConstraintValidatorTestCase<DeliverableEmailValidator>
 */
final class DeliverableEmailValidatorTest extends ConstraintValidatorTestCase
{
    /**
     * Lookups counted against the client.
     *
     * @author Claude
     */
    private int $lookups = 0;

    protected function createValidator(): DeliverableEmailValidator
    {
        $limiter = self::createStub(OutboundCheckLimiter::class);
        $limiter->method('consumeEmailDomain')->willReturnCallback(function (): void {
            $this->lookups++;
        });

        return new DeliverableEmailValidator(new DnsRecordResolver(), $limiter);
    }

    public function testEmptyString(): void
    {
        $this->validator->validate('', new DeliverableEmail());

        $this->assertNoViolation();
        self::assertSame(0, $this->lookups);
    }

    #[DataProvider('getDeliverableAddresses')]
    public function testDeliverableAddress(string $email): void
    {
        $this->validator->validate($email, new DeliverableEmail());

        $this->assertNoViolation();
        self::assertSame(1, $this->lookups);
    }

    /**
     * @return iterable<string, array{string}>
     *
     * @author Claude
     */
    public static function getDeliverableAddresses(): iterable
    {
        yield 'mail server' => ['johndoe@domain.com'];
        yield 'subdomain' => ['johndoe@a.b.c.d.domain.com'];
        yield 'international domain' => ['johndoe@déjà.com'];
        yield 'IPv6 address alone' => ['johndoe@' . DnsRecordResolver::IPV6_HOST];
    }

    #[DataProvider('getUndeliverableAddresses')]
    public function testUndeliverableAddress(string $email, int $lookups): void
    {
        $this->validator->validate($email, new DeliverableEmail());

        $this->buildViolation('email.undeliverable')
            ->setParameter('{{ value }}', '"' . $email . '"')
            ->setCode(DeliverableEmail::UNDELIVERABLE_ERROR)
            ->assertRaised();
        self::assertSame($lookups, $this->lookups);
    }

    /**
     * @return iterable<string, array{string, int}> Address, and lookups it costs.
     *
     * @author Claude
     */
    public static function getUndeliverableAddresses(): iterable
    {
        yield 'no domain' => ['johndoe', 0];
        yield 'local domain' => ['johndoe@localhost', 0];
        yield 'reserved domain' => ['johndoe@domain.TEST', 0];
        yield 'malformed domain' => ['johndoe@do main.com', 0];
        yield 'no record' => ['johndoe@' . DnsRecordResolver::NO_RECORD_HOST, 1];
        yield 'null MX' => ['johndoe@' . DnsRecordResolver::NULL_MX_HOST, 1];
        yield 'failed lookup' => ['johndoe@' . DnsRecordResolver::FAILING_HOST, 1];
    }

    public function testUnchangedReminderAddress(): void
    {
        $constraint = new DeliverableEmail(changeFlag: 'isReminderChanged');
        $apiKey = new LinkApiKey();

        $this->setObject($apiKey);
        $this->validator->validate('johndoe@' . DnsRecordResolver::NO_RECORD_HOST, $constraint);

        $this->assertNoViolation();
        self::assertSame(0, $this->lookups);

        $apiKey->isReminderChanged = true;
        $this->validator->validate('johndoe@domain.com', $constraint);

        self::assertSame(1, $this->lookups);
    }

    public function testWrongConstraint(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validator->validate('johndoe@domain.com', new Email());
    }

    public function testNonStringValue(): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validator->validate(42, new DeliverableEmail());
    }
}
