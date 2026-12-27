<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Link\Entity\Link;
use App\Responder\LinkPreviewResponder;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Link\Service\PreviewLinkService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint telling anyone where a link leads, without opening it.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/preview',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    methods: ['GET'],
    stateless: true
)]
final class PreviewLinkAction extends AbstractController
{
    public function __construct(
        private readonly PreviewLinkService $service,
        private readonly LinkPreviewResponder $responder
    ) {
    }

    /**
     * Answers the link reached by its identifier or its slug, without counting a visit.
     *
     * @author Claude
     */
    public function __invoke(#[ValueResolver(LinkValueResolver::class)] Link $link): JsonResponse
    {
        $link = $this->service->preview($link);

        return $this->responder->preview($link);
    }
}
