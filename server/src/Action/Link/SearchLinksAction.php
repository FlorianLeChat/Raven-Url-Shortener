<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Responder\LinkSearchResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Link\Service\SearchLinksService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator search the links of the instance, to manage any of them.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class SearchLinksAction extends AbstractController
{
    public function __construct(
        private readonly SearchLinksService $service,
        private readonly LinkSearchResponder $responder
    ) {
    }

    /**
     * Answers the page of the `page` query parameter, the first by default, of the links matching `query` in the state
     *  `state`, whatever their state when it is empty, in the order `sort`, the most recent first when it is empty.
     *
     * @author Claude
     */
    public function __invoke(
        #[MapQueryParameter] string $query = '',
        #[MapQueryParameter] string $state = '',
        #[MapQueryParameter] string $sort = '',
        #[MapQueryParameter] int $page = 1
    ): JsonResponse {
        $linkPage = $this->service->search($query, $state, $sort, $page);

        return $this->responder->page($linkPage);
    }
}
