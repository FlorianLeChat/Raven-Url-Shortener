<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Link\Service\ManagementKeys;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint describing the management API key the caller presents, without naming a link, so a client checks the key
 *  before it creates links with it.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/api-key',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class GetManagementKeyAction extends AbstractController
{
    public function __construct(
        private readonly ManagementKeys $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Answers the number of links of the key, their cap, the latest slug and the expiration date.
     *
     * @author Claude
     */
    public function __invoke(Caller $caller): JsonResponse
    {
        return $this->responder->managementKey($this->service->describe($caller));
    }
}
