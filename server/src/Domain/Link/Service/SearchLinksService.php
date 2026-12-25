<?php

declare(strict_types=1);

namespace App\Domain\Link\Service;

use App\Domain\Shared\Page;
use App\Domain\Shared\Message;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Enum\LinkState;
use App\Domain\Link\Port\LinkSearch;
use App\Domain\Shared\ValidationFailed;

/**
 * Finds the links an administrator looks for, so they can manage any link of the instance without its API key.
 *  Reserved to the administrators (see AdminRouteListener).
 *
 * @author Claude
 */
final readonly class SearchLinksService
{
    /**
     * Characters of a search: a target URL holds up to 2048, but a search names a part of it.
     */
    private const int MAX_QUERY_LENGTH = 255;

    public function __construct(
        private LinkSearch $repository
    ) {
    }

    /**
     * Reads a state filter: an empty value keeps every link.
     * @throws ValidationFailed When `state` names no state.
     *
     * @author Claude
     */
    private static function parseState(string $value): ?LinkState
    {
        if ($value === '') {
            return null;
        }

        return LinkState::tryFrom($value) ?? throw ValidationFailed::invalidChoice('state', $value);
    }

    /**
     * Answers a page of the links whose slug or target URL holds the query, case ignored, or whose UUID is the query,
     *  the most recent first. An empty query lists every link, and an empty state keeps them
     *  whatever their state (see LinkState).
     *  Both queries scan the links, since no index serves a `LIKE` on a part of a value: a page that holds the last
     *  match, partly filled, already gives the total, so it skips the count.
     * @throws ValidationFailed When the query is longer than 255 characters, the state is unknown or the page is
     *  below 1 or above Page::MAX_NUMBER.
     *
     * @return Page<Link>
     *
     * @author Claude
     */
    public function search(string $query, string $state, int $page): Page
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

        $linkState = self::parseState($state);
        $offset = Page::getOffset($page);
        $links = $this->repository->search($query, $linkState, $offset, Page::SIZE);
        $found = count($links);
        $isLastPage = ($found > 0 || $page === 1) && $found < Page::SIZE;
        $total = $isLastPage ? $offset + $found : $this->repository->countMatches($query, $linkState);

        return new Page($links, $total, $page);
    }
}
