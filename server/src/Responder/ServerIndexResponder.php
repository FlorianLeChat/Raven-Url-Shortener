<?php

declare(strict_types=1);

namespace App\Responder;

use Symfony\Component\HttpFoundation\Response;

/**
 * Builds the plain text banner of the root endpoint.
 * It holds no state: a FrankenPHP worker keeps it from one request to the next.
 */
final readonly class ServerIndexResponder
{
    private const string ASCII_INDEX = <<<EOT
::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::
::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::
:: ____                                     _   _          _     ____    _                      _                                 ::
::|  _ \    __ _  __   __   ___   _ __     | | | |  _ __  | |   / ___|  | |__     ___    _ __  | |_    ___   _ __     ___   _ __  ::
::| |_) |  / _` | \ \ / /  / _ \ | '_ \    | | | | | '__| | |   \___ \  | '_ \   / _ \  | '__| | __|  / _ \ | '_ \   / _ \ | '__| ::
::|  _ <  | (_| |  \ V /  |  __/ | | | |   | |_| | | |    | |    ___) | | | | | | (_) | | |    | |_  |  __/ | | | | |  __/ | |    ::
::|_| \_\  \__,_|   \_/    \___| |_| |_|    \___/  |_|    |_|   |____/  |_| |_|  \___/  |_|     \__|  \___| |_| |_|  \___| |_|    ::
::                                                                                                                                ::
::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::
::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::::

Version: %s.
Server is running. Response time: %s ms.
Ready to handle requests.
API documentation available at %s.
EOT;

    /**
     * @param string $version Version of the deployed API, set by the CI/CD pipeline.
     */
    public function __construct(
        private string $version
    ) {
    }

    /**
     * Answers the banner with the version of the API, the time spent handling the request and the address of the
     * documentation, which the server image publishes at `/docs` beside the API.
     * @param float $executionTime Milliseconds spent handling the request.
     * @param string $documentationUrl Absolute address of the documentation, on the host and base path of the request.
     */
    public function index(float $executionTime, string $documentationUrl): Response
    {
        return new Response(
            sprintf(self::ASCII_INDEX, $this->version, $executionTime, $documentationUrl),
            Response::HTTP_OK,
            [
                'Content-Type' => 'text/plain; charset=utf-8'
            ]
        );
    }
}
