<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Page;
use App\Domain\Link\ValueObject\FoundLink;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the response of the search of the administrators: each link as its owner reads it (see LinkNormalizer), with
 *  its visits.
 *
 * @author Claude
 */
final readonly class LinkSearchResponder
{
    /**
     * Answers a page of the links found, with the number of links matching on every page.
     *
     * @param Page<FoundLink> $page
     *
     * @author Claude
     */
    public function page(Page $page): JsonResponse
    {
        $normalize = static fn (FoundLink $found): array => LinkNormalizer::normalize($found->link, true) + [
            'totalVisits' => $found->totalVisits
        ];

        return new JsonResponse(PageNormalizer::normalize($page, $normalize));
    }
}
