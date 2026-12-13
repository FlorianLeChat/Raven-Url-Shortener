<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Statistics\ValueObject\Visitor;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use App\Domain\Link\Service\GetLinkDetailsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint reading the details of a shortened link, used by the client before any redirection.
 *
 * @author Florian Trayon
 */
#[Route(
    '/v{version}/link/{identifier}',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_PASSWORD],
    methods: ['GET'],
    stateless: true
)]
final class GetLinkAction extends AbstractController
{
    public function __construct(
        private readonly GetLinkDetailsService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Answers the link reached by its identifier or its slug and records the visit, in the statistics too, with what
     *  VisitorValueResolver keeps of the visitor.
     * Expired and password protected links are checked by GetLinkDetailsService.
     * No cache attribute: the response keeps the `no-cache, private` default of Symfony, since it may follow
     *  a password check and each request records a visit.
     *
     * @author Florian Trayon
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        Visitor $visitor
    ): JsonResponse {
        $link = $this->service->getLinkDetails($caller, $link, $visitor);

        return $this->responder->link($link);
    }
}
