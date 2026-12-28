<?php

declare(strict_types=1);

namespace App\Action\AccessKey;

use App\Domain\Shared\Caller;
use App\Responder\AccessKeyResponder;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Infrastructure\Http\OriginListener;
use App\Action\Request\UpdateAccessKeyRequest;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\AccessKey\Service\AccessKeyService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator change the name, the capabilities, the origins, the expiration date or the tools
 *  of an access key.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/access-key/{id}',
    requirements: ['version' => '1', 'id' => Requirement::UUID_V7],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['PATCH'],
    stateless: true
)]
final class UpdateAccessKeyAction extends AbstractController
{
    public function __construct(
        private readonly AccessKeyService $service,
        private readonly AccessKeyResponder $responder
    ) {
    }

    /**
     * Changes the key reached by its identifier with the fields of the request body and answers it. The key the request
     *  sends only takes a new name.
     *
     * @author Claude
     */
    public function __invoke(
        AccessKey $accessKey,
        Caller $caller,
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        UpdateAccessKeyRequest $input = new UpdateAccessKeyRequest()
    ): JsonResponse {
        $updatedAccessKey = $this->service->updateAccessKey(
            $accessKey,
            $input->capabilities,
            $input->allowedOrigins,
            $input->expiresAt,
            $caller->getApiKey(),
            $input->assistantTools,
            $input->name
        );

        return $this->responder->updated($updatedAccessKey, $caller->getApiKey());
    }
}
