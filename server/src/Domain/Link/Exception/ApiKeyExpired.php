<?php

declare(strict_types=1);

namespace App\Domain\Link\Exception;

use DateTimeImmutable;
use DateTimeInterface;
use App\Domain\Shared\InvalidCredential;

/**
 * Refusal of a management request sent with the right API key once it has expired. During its grace period,
 *  the key can still be rotated, and the refusal carries the deadline of that rotation; past it, the key is lost.
 *
 * @author Claude
 */
final class ApiKeyExpired extends InvalidCredential
{
    /**
     * @param DateTimeImmutable|null $rotationDeadline Last moment the key can be rotated, null once it is past.
     *
     * @author Claude
     */
    public function __construct(public readonly ?DateTimeImmutable $rotationDeadline)
    {
        if ($rotationDeadline === null) {
            parent::__construct('expired_for_good', translationDomain: 'api_key');

            return;
        }

        parent::__construct(
            'expired',
            ['%deadline%' => $rotationDeadline->format(DateTimeInterface::ATOM)],
            'api_key'
        );
    }
}
