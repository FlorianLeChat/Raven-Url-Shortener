<?php

declare(strict_types=1);

namespace App\Action;

use App\Domain\Entity\Link;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Service\ReportLinkService;
use App\Action\Request\ReportLinkRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Security\CaptchaVerifier;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting a visitor report a shortened link to the administrators.
 */
#[Route('/v{version}', requirements: ['version' => '1'], stateless: true)]
final class ReportLinkAction extends AbstractController
{
    public function __construct(
        private readonly CaptchaVerifier $captcha,
        private readonly ReportLinkService $service
    ) {
    }

    /**
     * Creates a report on the link reached by its identifier or its slug and answers it with a 201 status.
     * When the CAPTCHA is enabled, it first checks its solution, with CaptchaVerifier.
     * @throws UniqueConstraintViolationException|ORMException
     */
    #[Route('/link/{identifier}/report', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['POST'])]
    public function createReport(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] ReportLinkRequest $input = new ReportLinkRequest()
    ): JsonResponse {
        $this->captcha->verifyRequest($request);

        $report = $this->service->createReport($request, $link, $input);

        return new JsonResponse($report->toArray(), Response::HTTP_CREATED);
    }
}
