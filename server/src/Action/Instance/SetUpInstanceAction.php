<?php

declare(strict_types=1);

namespace App\Action\Instance;

use Random\RandomException;
use App\Responder\InstanceResponder;
use App\Action\Request\SetUpInstanceRequest;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Instance\Service\InstanceSetupService;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint of the setup page of a new instance: it takes the setup token printed by the console and the features
 *  chosen, and answers the first administrator API key, once.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/instance/setup',
    requirements: ['version' => '1'],
    methods: ['POST'],
    stateless: true
)]
final class SetUpInstanceAction extends AbstractController
{
    public function __construct(
        private readonly InstanceSetupService $service,
        private readonly InstanceResponder $responder
    ) {
    }

    /**
     * Sets the instance up and answers its administrator API key with a 201 status.
     * @throws RandomException
     *
     * @author Claude
     */
    public function __invoke(
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        SetUpInstanceRequest $input = new SetUpInstanceRequest()
    ): JsonResponse {
        $setup = $this->service->setUp($input->token, $input->linkCreation, $input->webhooks, $input->mqtt);

        return $this->responder->setUp($setup);
    }
}
