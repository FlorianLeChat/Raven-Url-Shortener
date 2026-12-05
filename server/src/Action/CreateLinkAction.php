<?php

declare(strict_types=1);

namespace App\Action;

use Random\RandomException;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Service\CreateLinkService;
use App\Action\Request\CreateLinkRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Security\CaptchaVerifier;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint creating a shortened link.
 */
#[Route('/v{version}', requirements: ['version' => '1'], stateless: true)]
final class CreateLinkAction extends AbstractController
{
    public function __construct(
        private readonly CaptchaVerifier $captcha,
        private readonly CreateLinkService $service
    ) {
    }

    /**
     * Creates a link from the request body and answers it with a 201 status.
     * When the CAPTCHA is enabled, it first checks its solution, with CaptchaVerifier.
     * Validation, URL reachability and slug uniqueness errors are raised by CreateLinkService.
     * @throws UniqueConstraintViolationException|ORMException|RandomException
     */
    #[Route('/link', methods: ['POST'])]
    public function createLink(
        Request $request,
        #[MapRequestPayload(validationFailedStatusCode: 400)] CreateLinkRequest $input = new CreateLinkRequest()
    ): JsonResponse {
        $this->captcha->verifyRequest($request);

        $link = $this->service->createLink($request, $input);

        return new JsonResponse($link->toArray(), Response::HTTP_CREATED);
    }
}
