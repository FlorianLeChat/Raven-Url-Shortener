<?php

declare(strict_types=1);

namespace App\Action;

use Random\RandomException;
use App\Domain\Entity\AccessKey;
use Psr\Cache\InvalidArgumentException;
use App\Domain\Service\AccessKeyService;
use Doctrine\ORM\Exception\ORMException;
use App\Action\Request\CreateAccessKeyRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Infrastructure\EventListener\OriginListener;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoints letting an administrator create, list and revoke the access keys.
 */
#[Route(
    '/v{version}',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    stateless: true
)]
final class AccessKeyAction extends AbstractController
{
    public function __construct(
        private readonly AccessKeyService $service
    ) {
    }

    /**
     * Creates a key from the `name`, `capabilities` and optional `allowedOrigins` and `expiresAt`
     *  of the request body, and answers it with its clear value and a 201 status.
     * @throws RandomException|UniqueConstraintViolationException|ORMException|InvalidArgumentException
     */
    #[Route('/access-key', methods: ['POST'])]
    public function createAccessKey(
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        CreateAccessKeyRequest $input = new CreateAccessKeyRequest()
    ): JsonResponse {
        $accessKey = $this->service->createAccessKey(
            $input->name,
            $input->capabilities,
            $input->allowedOrigins,
            $input->expiresAt
        );

        return new JsonResponse($accessKey->toArray(), Response::HTTP_CREATED);
    }

    /**
     * Answers every key, without their values.
     */
    #[Route('/access-key', methods: ['GET'])]
    public function listAccessKeys(): JsonResponse
    {
        $accessKeys = $this->service->listAccessKeys();
        $serializedKeys = array_map(static fn (AccessKey $accessKey) => $accessKey->toArray(), $accessKeys);

        return new JsonResponse($serializedKeys, Response::HTTP_OK);
    }

    /**
     * Revokes the key reached by its identifier and answers it.
     * @throws UniqueConstraintViolationException|ORMException|InvalidArgumentException
     */
    #[Route('/access-key/{id}', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    public function revokeAccessKey(AccessKey $accessKey): JsonResponse
    {
        $revokedAccessKey = $this->service->revokeAccessKey($accessKey);

        return new JsonResponse($revokedAccessKey->toArray(), Response::HTTP_OK);
    }
}
