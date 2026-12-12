<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Link\Service\DeleteLinkService;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Response;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint deleting a shortened link through its management API key.
 *
 * @author Florian Trayon
 */
#[Route(
    '/v{version}/link/{identifier}',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['DELETE'],
    stateless: true
)]
final class DeleteLinkAction extends AbstractController
{
    public function __construct(
        private readonly DeleteLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Deletes the link reached by its identifier or its slug and answers with an empty 204 response.
     *
     * @author Florian Trayon
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link
    ): Response {
        $this->service->deleteLink($caller, $link);

        return $this->responder->deleted();
    }
}
