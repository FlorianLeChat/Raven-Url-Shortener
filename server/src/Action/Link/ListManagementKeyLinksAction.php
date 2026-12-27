<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Responder\LinkResponder;
use App\Domain\Link\Service\LinkKeyService;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint listing the links of the management API key the caller presents, who names none of them.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/api-key/links',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class ListManagementKeyLinksAction extends AbstractController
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
    public function __invoke(Caller $caller, #[MapQueryParameter] int $page = 1): JsonResponse
    {
        $linkPage = $this->service->listPresentedLinks($caller, $page);

        return $this->responder->page($linkPage);
    }
}
