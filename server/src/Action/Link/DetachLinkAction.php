<?php

declare(strict_types=1);

namespace App\Action\Link;

use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Domain\Link\Service\LinkKeyService;
use App\Infrastructure\Http\OriginListener;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint taking a link off a management API key it shares with other links, through that key.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/api-key/detach',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class DetachLinkAction extends AbstractController
{
    public function __construct(
        private readonly LinkKeyService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Gives the link a new key of its own and answers with the link, which holds that key in `options.apiKey`, once.
     * @throws RandomException
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link
    ): JsonResponse {
        $link = $this->service->detach($caller, $link);

        return $this->responder->owned($link);
    }
}
