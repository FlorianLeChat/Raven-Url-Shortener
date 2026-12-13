<?php

declare(strict_types=1);

namespace App\Action\AccessKey;

use App\Domain\Shared\Caller;
use App\Responder\AccessKeyResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\AccessKey\Service\AccessKeyService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator list the access keys.
 */
#[Route(
    '/v{version}/access-key',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class ListAccessKeysAction extends AbstractController
{
    public function __construct(
        private readonly AccessKeyService $service,
        private readonly AccessKeyResponder $responder
    ) {
    }

    /**
     * Answers every key, without their values.
     */
    public function __invoke(Caller $caller): JsonResponse
    {
        $accessKeys = $this->service->listAccessKeys();

        return $this->responder->list($accessKeys, $caller->getApiKey());
    }
}
