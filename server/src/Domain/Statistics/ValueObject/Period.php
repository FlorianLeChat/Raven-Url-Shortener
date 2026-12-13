<?php

declare(strict_types=1);

namespace App\Domain\Statistics\ValueObject;

use DateTimeZone;
use DateTimeImmutable;
use App\Domain\Shared\Message;
use App\Domain\Shared\ValidationFailed;

/**
 * Days the statistics cover, today (UTC) included, from a choice of lengths: the visits are counted by UTC day,
 *  and the longest period is the year the visits are kept (see VisitCountCleanup).
 *
 * @author Claude
 */
final readonly class Period
{
    /**
     * Lengths of a period, in days.
     */
    public const array LENGTHS = [7, 30, 90, 365];

    /**
     * Length of a period when the request names none.
     */
    public const int DEFAULT_LENGTH = 30;

    /**
     * Format of a day in the statistics.
     */
    public const string DAY_FORMAT = 'Y-m-d';

    public DateTimeImmutable $from;

    public DateTimeImmutable $to;

    /**
     * @throws ValidationFailed When the length is not one of LENGTHS.
     */
    public function __construct(public int $days = self::DEFAULT_LENGTH)
    {
        if (!in_array($days, self::LENGTHS, true)) {
            throw ValidationFailed::single(
                'days',
                'INVALID_PERIOD_ERROR',
                $days,
                new Message('invalid_period', ['%lengths%' => implode(', ', self::LENGTHS)], 'statistics')
            );
        }

        $this->to = new DateTimeImmutable('today', new DateTimeZone('UTC'));
        $this->from = $this->to->modify(sprintf('-%d days', $days - 1));
    }

    /**
     * Lists every day of the period, the oldest first, so a day without a visit still has its place.
     *
     * @return list<string>
     */
    public function listDays(): array
    {
        $days = [];

        for ($day = $this->from; $day <= $this->to; $day = $day->modify('+1 day')) {
            $days[] = $day->format(self::DAY_FORMAT);
        }

        return $days;
    }
}
