<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Message;
use App\Domain\Link\Port\LinkSearch;
use App\Domain\Shared\ValidationFailed;
use App\Domain\Link\ValueObject\LinkPage;

/**
 * Finds the links an administrator looks for, so they can manage any link of the instance without its API key.
 *  Reserved to the administrators (see AdminRouteListener).
 *
 * @author Claude
 */
final readonly class SearchLinksService
{
    /**
     * Links on a page of results.
     */
    public const int PAGE_SIZE = 20;

    /**
     * Characters of a search: a target URL holds up to 2048, but a search names a part of it.
     */
    private const int MAX_QUERY_LENGTH = 255;

    public function __construct(
        private LinkSearch $repository
    ) {
    }

    /**
     * Answers a page of the links whose slug or target URL holds the query, case ignored, or whose UUID is the query,
     *  the most recent first. An empty query lists every link.
     *  Both queries scan the links, since no index serves a `LIKE` on a part of a value: a page that holds the last
     *  match, partly filled, already gives the total, so it skips the count.
     * @throws ValidationFailed When the query is longer than 255 characters or the page is below 1.
     *
     * @author Claude
     */
    public function search(string $query, int $page): LinkPage
    {
        $query = trim($query);

        if (mb_strlen($query) > self::MAX_QUERY_LENGTH) {
            $message = new Message(
                'This value is too long. It should have {{ limit }} character or less.'
                . '|This value is too long. It should have {{ limit }} characters or less.',
                ['{{ limit }}' => self::MAX_QUERY_LENGTH, '%count%' => self::MAX_QUERY_LENGTH],
                'validators'
            );

            throw ValidationFailed::single('query', 'TOO_LONG_ERROR', $query, $message);
        }

        if ($page < 1) {
            $message = new Message(
                'This value should be greater than or equal to {{ compared_value }}.',
                ['{{ compared_value }}' => 1],
                'validators'
            );

            throw ValidationFailed::single('page', 'TOO_LOW_ERROR', $page, $message);
        }

        $offset = ($page - 1) * self::PAGE_SIZE;
        $links = $this->repository->search($query, $offset, self::PAGE_SIZE);
        $found = count($links);
        $isLastPage = ($found > 0 || $page === 1) && $found < self::PAGE_SIZE;
        $total = $isLastPage ? $offset + $found : $this->repository->countMatches($query);

        return new LinkPage($links, $total, $page, self::PAGE_SIZE);
    }
}
