<?php

declare(strict_types=1);

namespace App\Action\Instance;

use App\Domain\Shared\Caller;
use App\Responder\InstanceResponder;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Instance\Service\InstanceSetupService;
use App\Domain\Instance\Service\InstanceSettingsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint telling a client whether the instance is set up, which features and settings it offers, and what the
 *  credential it sends unlocks.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/instance',
    requirements: ['version' => '1'],
    methods: ['GET'],
    stateless: true
)]
final class GetInstanceAction extends AbstractController
{
    public function __construct(
        private readonly InstanceSettingsService $service,
        private readonly InstanceSetupService $setupService,
        private readonly InstanceResponder $responder
    ) {
    }

    /**
     * Answers the public settings of the instance, all of them for the administrator, and the rights of the caller.
     *
     * @author Claude
     */
    public function __invoke(Caller $caller): JsonResponse
    {
        return $this->responder->settings($this->service->getSettings(), $this->setupService->isSetUp(), $caller);
    }
}
