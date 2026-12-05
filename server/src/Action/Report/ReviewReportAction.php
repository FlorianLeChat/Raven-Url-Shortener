<?php

declare(strict_types=1);

namespace App\Action\Report;

use App\Responder\ReportResponder;
use App\Domain\Report\Entity\Report;
use App\Action\Request\ReviewReportRequest;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Report\Service\ReviewReportService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator accept or reject the report of a link.
 */
#[Route(
    '/v{version}/report/{id}',
    requirements: ['version' => '1', 'id' => Requirement::UUID_V7],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['PATCH'],
    stateless: true
)]
final class ReviewReportAction extends AbstractController
{
    public function __construct(
        private readonly ReviewReportService $service,
        private readonly ReportResponder $responder
    ) {
    }

    /**
     * Records the decision of the `status` and `trusted` body fields on the report reached by its identifier,
     *  and answers the closed report.
     */
    public function __invoke(
        Report $report,
        #[MapRequestPayload(validationFailedStatusCode: 400)] ReviewReportRequest $input = new ReviewReportRequest()
    ): JsonResponse {
        $reviewedReport = $this->service->reviewReport($report, $input->status, $input->trusted);

        return $this->responder->reviewed($reviewedReport);
    }
}
