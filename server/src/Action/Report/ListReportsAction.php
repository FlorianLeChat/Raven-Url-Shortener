<?php

declare(strict_types=1);

namespace App\Action\Report;

use App\Responder\ReportResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Report\Service\ReviewReportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator list the reports, the pending ones by default.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/report',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['GET'],
    stateless: true
)]
final class ListReportsAction extends AbstractController
{
    public function __construct(
        private readonly ReviewReportService $service,
        private readonly ReportResponder $responder
    ) {
    }

    /**
     * Answers the page of the `page` query parameter, the first by default, of the reports of the `status` query parameter, `pending` when it is missing and every report when
     *  it is empty.
     *
     * @author Claude
     */
    public function __invoke(
        #[MapQueryParameter] string $status = 'pending',
        #[MapQueryParameter] int $page = 1
    ): JsonResponse {
        $reports = $this->service->listReports(ReviewReportService::parseStatus($status), $page);

        return $this->responder->page($reports);
    }
}
