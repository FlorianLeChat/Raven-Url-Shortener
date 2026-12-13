<?php

declare(strict_types=1);

namespace App\Action\Statistics;

use App\Responder\StatisticsResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Statistics\ValueObject\Period;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Statistics\Service\StatisticsService;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting the administrator read the state of the instance and the visits of all its links.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/statistics',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class GetInstanceStatisticsAction extends AbstractController
{
    public function __construct(
        private readonly StatisticsService $service,
        private readonly StatisticsResponder $responder
    ) {
    }

    /**
     * Answers the statistics of the instance over the last `days` days.
     *
     * @author Claude
     */
    public function __invoke(#[MapQueryParameter] int $days = Period::DEFAULT_LENGTH): JsonResponse
    {
        $summary = $this->service->getInstanceStatistics($days);

        return $this->responder->instance($summary);
    }
}
