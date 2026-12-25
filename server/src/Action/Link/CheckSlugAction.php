<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Responder\LinkResponder;
use App\Action\Request\CheckSlugRequest;
use App\Domain\Link\Service\SlugAvailability;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint telling the dashboard whether a custom slug is still free.
 *
 * @author Florian Trayon
 */
#[Route(
    '/v{version}/slug',
    requirements: ['version' => '1'],
    methods: ['POST'],
    stateless: true
)]
final class CheckSlugAction extends AbstractController
{
    public function __construct(
        private readonly SlugAvailability $slugAvailability,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Answers `{"available": true}` when no link uses the `slug` field of the request body yet, and refuses
     *  a missing, malformed or reserved slug with the violations of its field.
     *
     * @author Florian Trayon
     */
    public function __invoke(
        Caller $caller,
        #[MapRequestPayload(validationFailedStatusCode: 400)] CheckSlugRequest $input = new CheckSlugRequest()
    ): JsonResponse {
        $isAvailable = $this->slugAvailability->checkAvailability($caller, $input->slug);

        return $this->responder->slugAvailability($isAvailable);
    }
}
