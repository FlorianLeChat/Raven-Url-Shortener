<?php

declare(strict_types=1);

namespace App\Action;

use Exception;
use App\Domain\Entity\Link;
use Doctrine\ORM\Exception\ORMException;
use App\Action\Request\PatchLinkRequest;
use App\Domain\Service\UpdateLinkService;
use App\Action\Request\ReplaceLinkRequest;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Infrastructure\EventListener\OriginListener;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoints updating a shortened link through its management API key.
 */
#[Route(
    '/v{version}',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    stateless: true
)]
final class UpdateLinkAction extends AbstractController
{
    public function __construct(
        private readonly UpdateLinkService $service
    ) {
    }

    /**
     * Updates the single field named by `field` with `value`.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    #[Route('/link/{identifier}', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['PATCH'])]
    public function patchLink(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] PatchLinkRequest $input = new PatchLinkRequest()
    ): JsonResponse {
        $updatedLink = $this->service->patchLink($request, $link, $input);

        return new JsonResponse($updatedLink->toArray(), Response::HTTP_OK);
    }

    /**
     * Replaces the link with the request body, keeping the current value of every field left out.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    #[Route('/link/{identifier}', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['PUT'])]
    public function replaceLink(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link,
        #[MapRequestPayload(validationFailedStatusCode: 400)] ReplaceLinkRequest $input = new ReplaceLinkRequest()
    ): JsonResponse {
        $updatedLink = $this->service->replaceLink($request, $link, $input);

        return new JsonResponse($updatedLink->toArray(), Response::HTTP_OK);
    }
}
