<?php

declare(strict_types=1);

namespace App\Action\Link;

use Exception;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use App\Domain\Link\Service\RegenerateLinkService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint replacing the slug of a link with a random one through its management API key.
 */
#[Route(
    '/v{version}/link/{identifier}/slug/regenerate',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class RegenerateLinkSlugAction extends AbstractController
{
    public function __construct(
        private readonly RegenerateLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Gives the link reached by its identifier or its slug a new random slug and answers with the link.
     * @throws Exception
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link
    ): JsonResponse {
        $link = $this->service->regenerateSlug($caller, $link);

        return $this->responder->owned($link);
    }
}
