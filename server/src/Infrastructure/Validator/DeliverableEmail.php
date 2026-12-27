<?php

declare(strict_types=1);

namespace App\Infrastructure\Validator;

use Attribute;
use Symfony\Component\Validator\Constraint;

/**
 * Email address whose domain can receive mail: it is neither local nor reserved, and its DNS
 *  zone publishes an MX record, or an A or AAAA record as fallback, without a "null MX" record.
 * `changeFlag` names a boolean property of the validated object telling whether the address is new: without it, the
 *  address is checked each time.
 */
#[Attribute(Attribute::TARGET_PROPERTY)]
final class DeliverableEmail extends Constraint
{
    public const string UNDELIVERABLE_ERROR = '4c4d2e7b-5f0a-4d6e-9a43-1f3b8e2c7d90';

    protected const array ERROR_NAMES = [
        self::UNDELIVERABLE_ERROR => 'UNDELIVERABLE_ERROR'
    ];

    public string $message = 'email.undeliverable';

    public function __construct(public readonly ?string $changeFlag = null)
    {
        parent::__construct();
    }

    /**
     * Tells whether the object says that its address is the one already checked.
     *
     * @author Claude
     */
    public function isUnchanged(?object $object): bool
    {
        return $this->changeFlag !== null && $object !== null && $object->{$this->changeFlag} === false;
    }
}
