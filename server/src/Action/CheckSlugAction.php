<?php

declare(strict_types=1);

namespace App\Action;

use App\Action\Request\CheckSlugRequest;
use App\Domain\Service\CheckSlugService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint telling the dashboard whether a custom slug is still free.
 */
#[Route('/v{version}', requirements: ['version' => '1'], stateless: true)]
final class CheckSlugAction extends AbstractController
{
    public function __construct(
        private readonly CheckSlugService $service
    ) {
    }

    /**
     * Answers `{"available": true}` when no link uses the `slug` field of the request body yet.
     */
    #[Route('/slug', methods: ['POST'])]
    public function checkSlug(
        #[MapRequestPayload(validationFailedStatusCode: 400)] CheckSlugRequest $input = new CheckSlugRequest()
    ): JsonResponse {
        $isAvailable = $this->service->checkSlug($input->slug);

        return new JsonResponse(['available' => $isAvailable], Response::HTTP_OK);
    }
}
