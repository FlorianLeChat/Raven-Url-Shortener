<?php

declare(strict_types=1);

namespace App\Action\Trust;

use App\Responder\TrustRequestResponder;
use App\Domain\Trust\Entity\TrustRequest;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Action\Request\ReviewTrustRequestRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use App\Domain\Trust\Service\ReviewTrustRequestService;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator accept or reject the trust request of a link.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/trust-request/{id}',
    requirements: ['version' => '1', 'id' => Requirement::UUID_V7],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['PATCH'],
    stateless: true
)]
final class ReviewTrustRequestAction extends AbstractController
{
    public function __construct(
        private readonly ReviewTrustRequestService $service,
        private readonly TrustRequestResponder $responder
    ) {
    }

    /**
     * Records the decision of the `status` body field on the request reached by its identifier, and answers
     *  the closed request.
     *
     * @author Claude
     */
    public function __invoke(
        TrustRequest $request,
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        ReviewTrustRequestRequest $input = new ReviewTrustRequestRequest()
    ): JsonResponse {
        $reviewedRequest = $this->service->reviewRequest($request, $input->status);

        return $this->responder->reviewed($reviewedRequest);
    }
}
