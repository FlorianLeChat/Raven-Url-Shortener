<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Shared\Page;
use App\Domain\Trust\Entity\TrustRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the responses of the trust request endpoints: the request with its link (see LinkNormalizer).
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class TrustRequestResponder
{
    /**
     * Describes the request without its link, as the management of a link shows its latest request.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    public static function summarize(TrustRequest $request): array
    {
        return [
            'id' => $request->id,
            'reason' => $request->reason,
            'status' => $request->status->value,
            'reviewedAt' => $request->reviewedAt,
            'createdAt' => $request->createdAt
        ];
    }

    /**
     * Describes the request with its link and the target URL that link had then.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private static function normalize(TrustRequest $request): array
    {
        return [
            'link' => LinkNormalizer::normalize($request->link),
            'requestedUrl' => $request->requestedUrl
        ] + self::summarize($request);
    }

    /**
     * Answers the new request with a 201 status.
     *
     * @author Claude
     */
    public function created(TrustRequest $request): JsonResponse
    {
        return new JsonResponse(self::normalize($request), Response::HTTP_CREATED);
    }

    /**
     * Answers the reviewed request.
     *
     * @author Claude
     */
    public function reviewed(TrustRequest $request): JsonResponse
    {
        return new JsonResponse(self::normalize($request), Response::HTTP_OK);
    }

    /**
     * Answers a page of the requests listed, with their number on every page.
     *
     * @param Page<TrustRequest> $page
     *
     * @author Claude
     */
    public function page(Page $page): JsonResponse
    {
        return new JsonResponse(PageNormalizer::normalize($page, self::normalize(...)), Response::HTTP_OK);
    }
}
