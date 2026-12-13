<?php

declare(strict_types=1);

namespace App\Action\Statistics;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\StatisticsResponder;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Statistics\ValueObject\Period;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Domain\Statistics\Service\StatisticsService;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint reading the visit statistics of a link for its creator, through its API key, or for the administrator.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/link/{identifier}/statistics',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class GetLinkStatisticsAction extends AbstractController
{
    public function __construct(
        private readonly StatisticsService $service,
        private readonly StatisticsResponder $responder
    ) {
    }

    /**
     * Answers the visits of the link reached by its identifier or its slug over the last `days` days.
     *
     * @author Claude
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        #[MapQueryParameter] int $days = Period::DEFAULT_LENGTH
    ): JsonResponse {
        $summary = $this->service->getLinkStatistics($caller, $link, $days);

        return $this->responder->link($summary);
    }
}
