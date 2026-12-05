<?php

declare(strict_types=1);

namespace App\Action;

use Doctrine\DBAL\Exception;
use App\Domain\Entity\Report;
use Doctrine\ORM\Exception\ORMException;
use App\Action\Request\ReviewReportRequest;
use App\Domain\Service\ReviewReportService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Infrastructure\EventListener\OriginListener;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator accept or reject the report of a link.
 */
#[Route(
    '/v{version}',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    stateless: true
)]
final class ReviewReportAction extends AbstractController
{
    public function __construct(
        private readonly ReviewReportService $service
    ) {
    }

    /**
     * Records the decision of the `status` and `trusted` body fields on the report reached by its identifier,
     *  and answers the closed report.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    #[Route('/report/{id}', requirements: ['id' => Requirement::UUID_V7], methods: ['PATCH'])]
    public function reviewReport(
        Report $report,
        #[MapRequestPayload(validationFailedStatusCode: 400)] ReviewReportRequest $input = new ReviewReportRequest()
    ): JsonResponse {
        $reviewedReport = $this->service->reviewReport($report, $input->status, $input->trusted);

        return new JsonResponse($reviewedReport->toArray(), Response::HTTP_OK);
    }
}
