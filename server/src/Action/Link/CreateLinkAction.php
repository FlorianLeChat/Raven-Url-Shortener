<?php

declare(strict_types=1);

namespace App\Action\Link;

use Random\RandomException;
use App\Domain\Shared\Caller;
use App\Responder\LinkResponder;
use App\Action\Request\CreateLinkRequest;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Link\Service\CreateLinkService;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Security\CaptchaVerifier;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint creating a shortened link.
 *
 * @author Florian Trayon
 */
#[Route(
    '/v{version}/link',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class CreateLinkAction extends AbstractController
{
    public function __construct(
        private readonly CaptchaVerifier $captcha,
        private readonly CreateLinkService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Creates a link from the request body and answers it with a 201 status.
     * The `Authorization` header may carry an existing management key, which the link then joins.
     * When the CAPTCHA is enabled, it first checks its solution, with CaptchaVerifier.
     * Validation, URL reachability and slug uniqueness errors are raised by CreateLinkService.
     * @throws RandomException
     *
     * @author Florian Trayon
     */
    public function __invoke(
        Request $request,
        Caller $caller,
        #[MapRequestPayload(validationFailedStatusCode: 400)] CreateLinkRequest $input = new CreateLinkRequest()
    ): JsonResponse {
        $this->captcha->verifyRequest($request);

        $link = $this->service->createLink($caller, $input->url, $input->slug, $input->options->toInput());

        return $this->responder->created($link);
    }
}
