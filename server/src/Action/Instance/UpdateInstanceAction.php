<?php

declare(strict_types=1);

namespace App\Action\Instance;

use App\Domain\Shared\Caller;
use App\Responder\InstanceResponder;
use App\Infrastructure\Http\OriginListener;
use App\Action\Request\UpdateInstanceRequest;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Instance\Service\InstanceSettingsService;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting the administrator open or close the features of the instance.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/instance',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['PATCH'],
    stateless: true
)]
final class UpdateInstanceAction extends AbstractController
{
    public function __construct(
        private readonly InstanceSettingsService $service,
        private readonly InstanceResponder $responder
    ) {
    }

    /**
     * Opens or closes the features of the request body and answers the settings as they are now. The caller holds an
     *  active administrator key, so the instance is set up.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[MapRequestPayload(validationFailedStatusCode: 400)]
        UpdateInstanceRequest $input = new UpdateInstanceRequest()
    ): JsonResponse {
        $settings = $this->service->updateSettings($input->linkCreation, $input->webhooks, $input->mqtt);

        return $this->responder->settings($settings, true, $caller);
    }
}
