<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Link\Service\ManageLinkService;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint reading a shortened link for its management through its API key, without counting a visit.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/manage',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class GetManagedLinkAction extends AbstractController
{
    public function __construct(
        private readonly ManageLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Answers the link reached by its identifier or its slug, a disabled one included, with its latest trust request.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link
    ): JsonResponse {
        $managedLink = $this->service->getLink($caller, $link);

        return $this->responder->managed($managedLink);
    }
}
