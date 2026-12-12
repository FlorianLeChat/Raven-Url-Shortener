<?php

declare(strict_types=1);

namespace App\Action\Report;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\ReportResponder;
use App\Action\Request\ReportLinkRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use App\Domain\Report\Service\ReportLinkService;
use App\Infrastructure\Security\CaptchaVerifier;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting a visitor report a shortened link to the administrators.
 *
 * @author Florian Trayon
 */
#[Route(
    '/v{version}/link/{identifier}/report',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    methods: ['POST'],
    stateless: true
)]
final class ReportLinkAction extends AbstractController
{
    public function __construct(
        private readonly CaptchaVerifier $captcha,
        private readonly ReportLinkService $service,
        private readonly ReportResponder $responder
    ) {
    }

    /**
     * Creates a report on the link reached by its identifier or its slug and answers it with a 201 status.
     * When the CAPTCHA is enabled, it first checks its solution, with CaptchaVerifier.
     *
     * @author Florian Trayon
     */
    public function __invoke(
        Request $request,
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] ReportLinkRequest $input = new ReportLinkRequest()
    ): JsonResponse {
        $this->captcha->verifyRequest($request);

        $report = $this->service->createReport($caller, $link, $input->reason, $input->email);

        return $this->responder->created($report);
    }
}
