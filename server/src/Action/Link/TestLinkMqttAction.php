<?php

declare(strict_types=1);

namespace App\Action\Link;

use App\Domain\Shared\Caller;
use App\Domain\Link\Entity\Link;
use App\Responder\LinkResponder;
use App\Infrastructure\Http\OriginListener;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Http\LinkValueResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Requirement\Requirement;
use App\Domain\Link\Service\TestLinkDestinationService;
use Symfony\Component\HttpKernel\Attribute\ValueResolver;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoint publishing `link.ping` on the MQTT broker of a link through its management API key.
 */
#[Route(
    '/v{version}/link/{identifier}/mqtt/test',
    requirements: ['version' => '1', 'identifier' => Requirement::ASCII_SLUG],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    methods: ['POST'],
    stateless: true
)]
final class TestLinkMqttAction extends AbstractController
{
    public function __construct(
        private readonly TestLinkDestinationService $service,
        private readonly LinkResponder $responder
    ) {
    }

    /**
     * Publishes `link.ping` on the MQTT broker and answers whether the broker acknowledged it, with the broker,
     *  enabled again by a successful ping.
     */
    public function __invoke(
        Caller $caller,
        #[ValueResolver(LinkValueResolver::class)] Link $link
    ): JsonResponse {
        $isDelivered = $this->service->testMqtt($caller, $link);

        return $this->responder->mqttTested($link, $isDelivered);
    }
}
