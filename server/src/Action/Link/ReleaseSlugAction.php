<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Responder\LinkResponder;
use App\Action\Request\ReleaseSlugRequest;
use App\Infrastructure\Http\OriginListener;
use App\Domain\Link\Service\ReleaseSlugService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint letting an administrator make a slug available again after a link gave it up.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/slug/release',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::ADMIN_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class ReleaseSlugAction extends AbstractController
{
    public function __construct(
        private readonly ReleaseSlugService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Answers an empty 204 response once a link can take the slug again.
     *
     * @author Claude
     */
    public function __invoke(
        #[MapRequestPayload(validationFailedStatusCode: 400)] ReleaseSlugRequest $input = new ReleaseSlugRequest()
    ): Response {
        $this->service->release($input->slug);

        return $this->responder->done();
    }
}
