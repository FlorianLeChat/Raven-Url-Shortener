<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Action\Request\AttachLinkRequest;
use App\Domain\Link\Service\LinkKeyService;
use App\Infrastructure\Http\OriginListener;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint moving a link to another management API key, through both keys.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/api-key/attach',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class AttachLinkAction extends AbstractController
{
    public function __construct(
        private readonly LinkKeyService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Moves the link to the key of the body and answers with the link, which follows that key from then on.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] AttachLinkRequest $input = new AttachLinkRequest()
    ): JsonResponse {
        $link = $this->service->attach($caller, $link, $input->apiKey);

        return $this->responder->owned($link);
    }
}
