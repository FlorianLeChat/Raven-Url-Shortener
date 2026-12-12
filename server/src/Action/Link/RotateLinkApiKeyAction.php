<?php

declare(strict_types=1);

namespace App\Action\Link;

use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use App\Domain\Link\Service\RegenerateLinkService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint replacing the management API key of a link through the current one.
 */
#[Route(
    '/v{version}/link/{identifier}/api-key/rotate',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class RotateLinkApiKeyAction extends AbstractController
{
    public function __construct(
        private readonly RegenerateLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Replaces the API key of the link reached by its identifier or its slug and answers with the link,
     *  which holds the new key in `options.apiKey`, once.
     * @throws RandomException
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link
    ): JsonResponse {
        $link = $this->service->rotateApiKey($caller, $link);

        return $this->responder->owned($link);
    }
}
