<?php

declare(strict_types=1);

namespace App\Action\Statistics;

use App\Domain\Shared\Caller;
use App\Responder\StatisticsResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Statistics\ValueObject\Period;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Statistics\Service\LinkRankingService;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint comparing the visits of the links of a management API key, through that key.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/api-key/statistics',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class RankKeyLinksAction extends AbstractController
{
    public function __construct(
        private readonly LinkRankingService $service,
        private readonly StatisticsResponder $responder
    ) {
    }

    /**
     * Answers the links of the key by their visits over the last `days` days, the most visited first.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[MapQueryParameter] int $days = Period::DEFAULT_LENGTH
    ): JsonResponse {
        $ranking = $this->service->rankLinks($caller, $days);

        return $this->responder->ranking($ranking);
    }
}
