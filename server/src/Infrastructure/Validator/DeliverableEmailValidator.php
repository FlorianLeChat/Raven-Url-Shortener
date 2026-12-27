<?php

declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Symfony\Component\Validator\Constraint;
use App\Domain\Link\Port\OutboundCheckLimiter;
use Symfony\Component\Validator\ConstraintValidator;
use App\Domain\Link\Exception\TooManyOutboundChecks;
use Egulias\EmailValidator\Validation\DNSCheckValidation;
use Egulias\EmailValidator\Validation\DNSGetRecordWrapper;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks the DNS zone of the email address domain for the DeliverableEmail constraint.
 * A failed DNS lookup also rejects the address: it cannot be proven to receive mail.
 * Each lookup holds a thread of the server until it is answered, so it is counted against the client before it leaves
 *  (see OutboundCheckLimiter), and only the whole domain is looked up, never its parents.
 */
final class DeliverableEmailValidator extends ConstraintValidator
{
    public function __construct(
        private readonly DNSGetRecordWrapper $dnsResolver,
        private readonly OutboundCheckLimiter $outboundLimiter
    ) {
    }

    /**
     * Reads the domain of the address, in ASCII.
     *
     * @return string|null Null when no DNS server needs to be asked: the domain is malformed, local or reserved.
     *
     * @author Claude
     */
    private static function readDomain(string $email): ?string
    {
        $name = substr((string) strrchr($email, '@'), 1);
        $domain = $name === '' ? false : idn_to_ascii($name);

        if ($domain === false || filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return null;
        }

        $labels = explode('.', strtolower($domain));
        $isReserved = in_array(end($labels), DNSCheckValidation::RESERVED_DNS_TOP_LEVEL_NAMES, true);

        return count($labels) < 2 || $isReserved ? null : $domain;
    }

    /**
     * Tells whether the domain publishes an MX record, or an A or AAAA record as fallback, and no "null MX" record,
     *  which refuses every mail.
     *
     * @author Claude
     */
    private function receivesMail(string $domain): bool
    {
        $result = $this->dnsResolver->getRecords($domain, DNS_A | DNS_MX);

        if ($result->withError()) {
            return false;
        }

        $records = $result->getRecords();
        $isNullMx = static fn (array $record): bool => $record['type'] === 'MX'
            && in_array($record['target'], ['', '.'], true);

        if ($records !== []) {
            return !array_any($records, $isNullMx);
        }

        $fallback = $this->dnsResolver->getRecords($domain, DNS_AAAA);

        return !$fallback->withError() && $fallback->getRecords() !== [];
    }

    /**
     * Adds a violation when the domain cannot receive mail. A null or empty value is left
     *  to the NotBlank constraint, and a value the constraint tells unchanged was checked when it was set.
     * @throws UnexpectedTypeException When the constraint is not a DeliverableEmail.
     * @throws UnexpectedValueException When the value is not a string.
     * @throws TooManyOutboundChecks When the client has used its checks of the day.
     */
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof DeliverableEmail) {
            throw new UnexpectedTypeException($constraint, DeliverableEmail::class);
        }

        if ($value === null || $value === '' || $constraint->isUnchanged($this->context->getObject())) {
            return;
        }

        if (!is_string($value)) {
            throw new UnexpectedValueException($value, 'string');
        }

        $domain = self::readDomain($value);

        if ($domain !== null) {
            $this->outboundLimiter->consumeEmailDomain();
        }

        if ($domain !== null && $this->receivesMail($domain)) {
            return;
        }

        $this->context->buildViolation($constraint->message)
            ->setParameter('{{ value }}', $this->formatValue($value))
            ->setCode(DeliverableEmail::UNDELIVERABLE_ERROR)
            ->addViolation();
    }
}
