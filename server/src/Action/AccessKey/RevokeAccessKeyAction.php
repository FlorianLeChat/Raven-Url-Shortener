<?php

declare(strict_types=1);

namespace App\Action\AccessKey;

use App\Domain\Shared\Caller;
use App\Responder\AccessKeyResponder;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\AccessKey\Service\AccessKeyService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator revoke an access key.
 */
#[Route(
    '/v{version}/access-key/{id}',
    requirements: ['version' => '1', 'id' => Requirement::UUID_V7],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['DELETE'],
    stateless: true
)]
final class RevokeAccessKeyAction extends AbstractController
{
    public function __construct(
        private readonly AccessKeyService $service,
        private readonly AccessKeyResponder $responder
    ) {
    }

    /**
     * Revokes the key reached by its identifier and answers it, unless it is the key the request sends.
     */
    public function __invoke(AccessKey $accessKey, Caller $caller): JsonResponse
    {
        $revokedAccessKey = $this->service->revokeAccessKey($accessKey, $caller->getApiKey());

        return $this->responder->revoked($revokedAccessKey);
    }
}
