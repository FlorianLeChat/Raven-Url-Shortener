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
 * Endpoint letting the owner of a shortened link disable it or enable it again through its API key:
 *  `POST /v1/link/{identifier}/disable` and `POST /v1/link/{identifier}/enable`.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/{state}',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG, 'state' => 'enable|disable'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class SetLinkStateAction extends AbstractController
{
    /**
     * Segment of the route enabling the link.
     */
    private const string ENABLE = 'enable';

    public function __construct(
        private readonly ManageLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Switches the link reached by its identifier or its slug to the state of the route and answers the link.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        string $state
    ): JsonResponse {
        $link = $this->service->setEnabled($caller, $link, $state === self::ENABLE);

        return $this->responder->owned($link);
    }
}
