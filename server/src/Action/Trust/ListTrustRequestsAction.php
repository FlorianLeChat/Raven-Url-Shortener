<?php

declare(strict_types=1);

namespace App\Action\Trust;

use App\Responder\TrustRequestResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Trust\Service\ReviewTrustRequestService;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator list the trust requests, the pending ones by default.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/trust-request',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class ListTrustRequestsAction extends AbstractController
{
    public function __construct(
        private readonly ReviewTrustRequestService $service,
        private readonly TrustRequestResponder $responder
    ) {
    }

    /**
     * Answers the page of the `page` query parameter, the first by default, of the requests of the `status` query parameter, `pending` when it is missing and every request when
     *  it is empty.
     *
     * @author Claude
     */
    public function __invoke(
        #[MapQueryParameter] string $status = 'pending',
        #[MapQueryParameter] int $page = 1
    ): JsonResponse {
        $requests = $this->service->listRequests(ReviewTrustRequestService::parseStatus($status), $page);

        return $this->responder->page($requests);
    }
}
