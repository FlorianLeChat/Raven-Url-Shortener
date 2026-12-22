<?php

declare(strict_types=1);

namespace App\Action\Instance;

use App\Responder\InstanceResponder;
use App\Action\Request\CheckSetupTokenRequest;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Instance\Service\InstanceSetupService;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint of the setup page of a new instance checking the setup token before the visitor fills in the settings.
 *  The token stays valid for SetUpInstanceAction.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/instance/setup-token',
    requirements: ['version' => '1'],
    methods: ['POST'],
    stateless: true
)]
final class CheckSetupTokenAction extends AbstractController
{
    public function __construct(
        private readonly InstanceSetupService $service,
        private readonly InstanceResponder $responder
    ) {
    }

    /**
     * Answers an empty 204 response when the token can set the instance up.
     *
     * @author Claude
     */
    public function __invoke(
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        CheckSetupTokenRequest $input = new CheckSetupTokenRequest()
    ): Response {
        $this->service->checkSetupToken($input->token);

        return $this->responder->done();
    }
}
