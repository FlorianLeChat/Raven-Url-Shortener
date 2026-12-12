<?php

declare(strict_types=1);

namespace App\Action\Trust;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\TrustRequestResponder;
use App\Infrastructure\Http\OriginListener;
use App\Action\Request\RequestTrustRequest;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use App\Domain\Trust\Service\RequestTrustService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting the owner of a link ask the administrator to trust it, through its API key.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/trust-request',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class RequestLinkTrustAction extends AbstractController
{
    public function __construct(
        private readonly RequestTrustService $service,
        private readonly TrustRequestResponder $responder
    ) {
    }

    /**
     * Files the request of the `reason` body field on the link reached by its identifier or its slug.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] RequestTrustRequest $input = new RequestTrustRequest()
    ): JsonResponse {
        $request = $this->service->requestTrust($caller, $link, $input->reason);

        return $this->responder->created($request);
    }
}
