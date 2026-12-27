<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Link\Entity\Link;
use App\Responder\LinkPreviewResponder;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Link\Service\PreviewLinkService;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint drawing the QR code of a link.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/qr-code',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    methods: ['GET'],
    stateless: true
)]
final class GetLinkQrCodeAction extends AbstractController
{
    public function __construct(
        private readonly PreviewLinkService $service,
        private readonly LinkPreviewResponder $responder
    ) {
    }

    /**
     * Answers a PNG image leading to the link by the identifier or the slug of the route.
     *
     * @author Claude
     */
    public function __invoke(
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        string $identifier
    ): Response {
        $image = $this->service->drawQrCode($link, $identifier);

        return $this->responder->qrCode($image);
    }
}
