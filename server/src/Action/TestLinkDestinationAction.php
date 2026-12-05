<?php

declare(strict_types=1);

namespace App\Action;

use App\Domain\Entity\Link;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Infrastructure\Notifier\WebhookSender;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use App\Infrastructure\Repository\LinkRepository;
use App\Domain\Service\TestLinkDestinationService;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Infrastructure\EventListener\OriginListener;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

/**
 * Endpoints sending a test event to the webhook or the MQTT broker of a shortened link,
 *  through its management API key.
 */
#[Route(
    '/v{version}',
    requirements: ['version' => '1'],
    defaults: [OriginListener::CREDENTIALS_ROUTE => OriginListener::LINK_API_KEY],
    stateless: true
)]
final class TestLinkDestinationAction extends AbstractController
{
    public function __construct(
        private readonly TestLinkDestinationService $service
    ) {
    }

    /**
     * Sends `link.ping` to the webhook and answers whether the endpoint accepted it, with its status code
     *  and the webhook, enabled again by a successful ping.
     */
    #[Route('/link/{identifier}/webhook/test', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['POST'])]
    public function testWebhook(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link
    ): JsonResponse {
        $statusCode = $this->service->testWebhook($request, $link);

        return new JsonResponse([
            'delivered' => WebhookSender::isSuccessful($statusCode),
            'statusCode' => $statusCode,
            'webhook' => $link->apiKey?->webhook?->toArray()
        ], Response::HTTP_OK);
    }

    /**
     * Publishes `link.ping` on the MQTT broker and answers whether the broker acknowledged it, with the broker,
     *  enabled again by a successful ping.
     */
    #[Route('/link/{identifier}/mqtt/test', requirements: ['identifier' => Requirement::ASCII_SLUG], methods: ['POST'])]
    public function testMqtt(
        Request $request,
        #[MapEntity(expr: LinkRepository::FIND_BY_IDENTIFIER)] Link $link
    ): JsonResponse {
        $isDelivered = $this->service->testMqtt($request, $link);

        return new JsonResponse([
            'delivered' => $isDelivered,
            'mqtt' => $link->apiKey?->mqttBroker?->toArray()
        ], Response::HTTP_OK);
    }
}
