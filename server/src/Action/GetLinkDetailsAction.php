<?php

declare(strict_types=1);

namespace App\Action;

use App\Domain\Entity\Link;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\Exception\ORMException;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Service\GetLinkDetailsService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use App\Infrastructure\Repository\LinkRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Infrastructure\EventListener\OriginListener;
use Symfony\Component\Routing\Requirement\Requirement;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint reading the details of a shortened link, used by the client before any redirection.
 */
#[Route(
    '/v{version}',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_PASSWORD],
    stateless: true
)]
final class GetLinkDetailsAction extends AbstractController
{
    public function __construct(
        private readonly GetLinkDetailsService $service
    ) {
    }

    /**
     * Answers the link reached by its identifier or its slug and records the visit.
     * Expired and password protected links are checked by GetLinkDetailsService.
     * No cache attribute: the response keeps the `no-cache, private` default of Symfony, since it may follow
     *  a password check and each request records a visit.
     * @throws UniqueConstraintViolationException|ORMException|Exception
     */
    #[Route('/link/{identifier}', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['GET'])]
    public function getLinkDetails(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link
    ): JsonResponse {
        $link = $this->service->getLinkDetails($request, $link);

        return new JsonResponse($link->toArray(), Response::HTTP_OK);
    }
}
