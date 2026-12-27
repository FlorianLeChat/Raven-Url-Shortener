<?php

declare(strict_types=1);

namespace App\Action\Mcp;

use Exception;
use App\Responder\McpResponder;
use App\Infrastructure\Mcp\McpError;
use App\Infrastructure\Mcp\McpServer;
use App\Infrastructure\Mcp\McpMessage;
use Psr\Cache\InvalidArgumentException;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Instance\Exception\McpDisabled;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Service\InstanceSettingsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;

/**
 * Endpoint of the Model Context Protocol, through which an AI assistant creates and manages short links.
 *
 * @author Claude
 */
#[Route(
    '/v{version}/mcp',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class HandleMcpMessageAction extends AbstractController
{
    public function __construct(
        private readonly McpServer $server,
        private readonly McpResponder $responder,
        private readonly InstanceSettingsService $settings
    ) {
    }

    /**
     * Answers the JSON-RPC message of the body: a request with its result or its error, a notification with an empty
     *  202 response.
     * @throws McpDisabled When the administrator closed the server.
     * @throws UnsupportedMediaTypeHttpException When the body is not declared as JSON.
     * @throws InvalidArgumentException When the cache refuses a key, which never happens with a hash.
     * @throws Exception
     *
     * @author Claude
     */
    public function __invoke(Request $request): Response
    {
        $this->settings->ensureMcp();

        if ($request->getContentTypeFormat() !== 'json') {
            throw new UnsupportedMediaTypeHttpException();
        }

        try {
            $message = McpMessage::fromRequest($request);

            return $message->isNotification()
                ? $this->responder->accepted()
                : $this->responder->result($message->id, $this->server->handle($request, $message));
        } catch (McpError $error) {
            return $this->responder->error($error);
        }
    }
}
