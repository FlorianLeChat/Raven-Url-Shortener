<?php

declare(strict_types=1);

namespace App\Action\Server;

use App\Responder\ServerIndexResponder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Root endpoint, used as a health check by Docker and as a landing page for curious visitors.
 *
 * @author Florian Trayon
 */
#[Route('/', methods: ['GET'], stateless: true)]
final class ServerIndexAction extends AbstractController
{
    public function __construct(
        private readonly ServerIndexResponder $responder
    ) {
    }

    /**
     * Answers a plain text banner with the time spent handling the request, the version of the API and the address
     * of its documentation, built from the request so it follows the host and base path the visitor used.
     * `REQUEST_TIME_FLOAT` is missing when the request does not come from a web server: the time then starts now.
     *
     * @author Florian Trayon
     */
    public function __invoke(Request $request): Response
    {
        $requestTime = $request->server->get('REQUEST_TIME_FLOAT');

        if (!is_float($requestTime)) {
            $requestTime = microtime(true);
        }

        $currentTime = microtime(true);
        $executionTime = round(($currentTime - $requestTime) * 1000, 3);

        return $this->responder->index($executionTime, $request->getUriForPath('/docs'));
    }
}
