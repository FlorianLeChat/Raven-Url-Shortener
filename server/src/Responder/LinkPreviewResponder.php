<?php

declare(strict_types=1);

namespace App\Responder;

use App\Domain\Link\Entity\Link;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Builds the responses about a link given to someone who has not opened it.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 *
 * @author Claude
 */
final readonly class LinkPreviewResponder
{
    /**
     * Answers where the link leads, without its visits nor its options.
     *
     * @author Claude
     */
    public function preview(Link $link): JsonResponse
    {
        return new JsonResponse([
            'slug' => $link->slug,
            'url' => $link->url,
            'trusted' => $link->trust->granted,
            'expiresAt' => $link->expiresAt,
            'createdAt' => $link->createdAt
        ], Response::HTTP_OK);
    }

    /**
     * Answers the QR code of a link as a PNG image.
     *
     * @author Claude
     */
    public function qrCode(string $image): Response
    {
        return new Response($image, Response::HTTP_OK, ['Content-Type' => 'image/png']);
    }
}
