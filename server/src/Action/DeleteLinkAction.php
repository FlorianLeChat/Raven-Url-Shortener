<?php

declare(strict_types=1);

namespace App\Action;

use App\Domain\Entity\Link;
use Doctrine\ORM\Exception\ORMException;
use App\Domain\Service\DeleteLinkService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use App\Infrastructure\Repository\LinkRepository;
use App\Infrastructure\EventListener\OriginListener;
use Symfony\Component\Routing\Requirement\Requirement;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint deleting a shortened link through its management API key.
 */
#[Route(
    '/v{version}',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    stateless: true
)]
final class DeleteLinkAction extends AbstractController
{
    public function __construct(
        private readonly DeleteLinkService $service
    ) {
    }

    /**
     * Deletes the link reached by its identifier or its slug and answers with an empty 204 response.
     * @throws UniqueConstraintViolationException|ORMException
     */
    #[Route('/link/{identifier}', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['DELETE'])]
    public function deleteLink(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link
    ): Response {
        $this->service->deleteLink($request, $link);

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
