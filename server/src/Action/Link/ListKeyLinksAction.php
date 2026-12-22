<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Domain\Link\Service\LinkKeyService;
use App\Infrastructure\Http\OriginListener;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint listing the links that share the management API key of a link, through that key.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/api-key/links',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class ListKeyLinksAction extends AbstractController
{
    public function __construct(
        private readonly LinkKeyService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Answers the page of the `page` query parameter, the first by default, of the links the key manages.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        #[MapQueryParameter] int $page = 1
    ): JsonResponse {
        $linkPage = $this->service->listLinks($caller, $link, $page);

        return $this->responder->page($linkPage);
    }
}
