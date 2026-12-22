<?php

declare(strict_types=1);

namespace App\Domain\Link\ValueObject;

use App\Domain\Shared\Message;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\ValidationFailed;

/**
 * One page of links, searched by an administrator or managed by one key, with the number of links on every page.
 *
 * @author Claude
 */
final readonly class LinkPage
{
    /**
     * @param Link[] $links
     */
    public function __construct(
        public array $links,
        public int $total,
        public int $page,
        public int $pageSize
    ) {
    }

    /**
     * Refuses a page number below 1, the first page.
     * @throws ValidationFailed
     *
     * @author Claude
     */
    public static function checkPage(int $page): void
    {
        if ($page >= 1) {
            return;
        }

        $message = new Message(
            'This value should be greater than or equal to {{ compared_value }}.',
            ['{{ compared_value }}' => 1],
            'validators'
        );

        throw ValidationFailed::single('page', 'TOO_LOW_ERROR', $page, $message);
    }
}
