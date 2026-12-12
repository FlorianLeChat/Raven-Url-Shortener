<?php

declare(strict_types=1);

namespace App\Action\Link;

use Exception;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Action\Request\PatchLinkRequest;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Link\Service\UpdateLinkService;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint updating a single field of a shortened link through its management API key.
 *
 * @author Florian Trayon
 */
#[Route(
    '/v{version}/link/{identifier}',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['PATCH'],
    stateless: true
)]
final class PatchLinkAction extends AbstractController
{
    public function __construct(
        private readonly UpdateLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Updates the single field named by `field` with `value`.
     * @throws Exception
     *
     * @author Florian Trayon
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] PatchLinkRequest $input = new PatchLinkRequest()
    ): JsonResponse {
        $updatedLink = $this->service->patchLink($caller, $link, $input->field, $input->value);

        return $this->responder->owned($updatedLink);
    }
}
