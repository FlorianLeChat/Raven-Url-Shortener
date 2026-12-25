<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * One page of a list, with the number of items on every page.
 *
 * @template T of object
 *
 * @author Claude
 */
final readonly class Page
{
    /**
     * Items on a page.
     *
     * @author Claude
     */
    public const int SIZE = 20;

    /**
     * Last page a request may ask for: far beyond any list, it keeps the offset of the page within an integer.
     *
     * @author Claude
     */
    public const int MAX_NUMBER = 1_000_000;

    /**
     * @param T[] $items
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $number
    ) {
    }

    /**
     * Counts the items before the page, once its number is known to be one: 1 is the first page.
     * @throws ValidationFailed When the number is below 1 or above MAX_NUMBER.
     *
     * @author Claude
     */
    public static function getOffset(int $number): int
    {
        $isTooLow = $number < 1;
        $isTooHigh = $number > self::MAX_NUMBER;

        if (!$isTooLow && !$isTooHigh) {
            return ($number - 1) * self::SIZE;
        }

        $message = new Message(
            $isTooLow
                ? 'This value should be greater than or equal to {{ compared_value }}.'
                : 'This value should be less than or equal to {{ compared_value }}.',
            ['{{ compared_value }}' => $isTooLow ? 1 : self::MAX_NUMBER],
            'validators'
        );

        throw ValidationFailed::single('page', $isTooLow ? 'TOO_LOW_ERROR' : 'TOO_HIGH_ERROR', $number, $message);
    }
}
