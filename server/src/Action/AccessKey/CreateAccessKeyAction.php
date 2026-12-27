<?php

declare(strict_types=1);

namespace App\Action\AccessKey;

use Random\RandomException;
use App\Responder\AccessKeyResponder;
use App\Infrastructure\Http\OriginListener;
use App\Action\Request\CreateAccessKeyRequest;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\AccessKey\Service\AccessKeyService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator create an access key.
 */
#[Route(
    '/v{version}/access-key',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class CreateAccessKeyAction extends AbstractController
{
    public function __construct(
        private readonly AccessKeyService $service,
        private readonly AccessKeyResponder $responder
    ) {
    }

    /**
     * Creates a key from the `name`, `capabilities` and optional `allowedOrigins`, `expiresAt`
     *  and `assistantTools` of the request body, and answers it with its clear value and a 201 status.
     * @throws RandomException
     */
    public function __invoke(
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        CreateAccessKeyRequest $input = new CreateAccessKeyRequest()
    ): JsonResponse {
        $accessKey = $this->service->createAccessKey(
            $input->name,
            $input->capabilities,
            $input->allowedOrigins,
            $input->expiresAt,
            $input->assistantTools
        );

        return $this->responder->created($accessKey);
    }
}
