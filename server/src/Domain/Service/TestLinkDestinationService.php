<?php

namespace App\Domain\Service;

use App\Kernel;
use App\Domain\Entity\Link;
use App\Domain\Entity\LinkWebhook;
use App\Domain\Entity\LinkMqttBroker;
use Symfony\Component\HttpFoundation\Request;
use App\Domain\Service\Abstract\BaseLinkService;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/**
 * Sends `link.ping` to the webhook or the MQTT broker of a link on behalf of its owner, so they can check
 *  their destination receives the events without visiting their link.
 * A disabled or reported link cannot be tested. The ping counts against the limit of the destination.
 */
final class TestLinkDestinationService extends BaseLinkService
{
    /**
     * Checks the API key of the link, then that the link can be managed.
     * @throws UnauthorizedHttpException|AccessDeniedHttpException
     */
    private function checkManagement(Request $request, Link $link): void
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkApiKey($link, $request);
        $this->checkEnabled($link);
        $this->checkForReports($link);
    }

    /**
     * Turns the limit of the destination into the `429` answer of the API.
     */
    private function createLimitException(RateLimitExceededException $exception): TooManyRequestsHttpException
    {
        $retryAfter = $exception->getRetryAfter()->getTimestamp() - time();
        $message = $this->translator->trans('too_many_requests', domain: 'http');

        return new TooManyRequestsHttpException($retryAfter, $message);
    }

    /**
     * @throws BadRequestHttpException When the link has no webhook.
     */
    private function getWebhook(Link $link): LinkWebhook
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $webhook = $link->apiKey?->webhook;

        if ($webhook === null) {
            throw new BadRequestHttpException($this->translator->trans('missing', domain: 'webhook'));
        }

        return $webhook;
    }

    /**
     * @throws BadRequestHttpException When the link has no MQTT broker.
     */
    private function getBroker(Link $link): LinkMqttBroker
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $broker = $link->apiKey?->mqttBroker;

        if ($broker === null) {
            throw new BadRequestHttpException($this->translator->trans('mqtt_missing', domain: 'webhook'));
        }

        return $broker;
    }

    /**
     * Sends the ping to the webhook, and answers the status code of the endpoint, null when it could not
     *  be reached. A ping answered with a 2xx status enables a disabled webhook again.
     * @throws UnauthorizedHttpException|AccessDeniedHttpException|BadRequestHttpException
     * @throws TooManyRequestsHttpException When the webhook has used its events of the minute.
     */
    public function testWebhook(Request $request, Link $link): ?int
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkManagement($request, $link);

        try {
            return $this->notifier->ping($link, $this->getWebhook($link));
        } catch (RateLimitExceededException $exception) {
            throw $this->createLimitException($exception);
        }
    }

    /**
     * Publishes the ping on the MQTT broker, and tells whether the broker acknowledged it.
     *  An acknowledged ping enables a disabled broker again.
     * @throws UnauthorizedHttpException|AccessDeniedHttpException|BadRequestHttpException
     * @throws TooManyRequestsHttpException When the broker has used its events of the minute.
     */
    public function testMqtt(Request $request, Link $link): bool
    {
        $this->logger->debug(sprintf(Kernel::LOG_FUNCTION, basename(__FILE__), __NAMESPACE__, __FUNCTION__, __LINE__));

        $this->checkManagement($request, $link);

        try {
            return $this->notifier->pingMqtt($link, $this->getBroker($link));
        } catch (RateLimitExceededException $exception) {
            throw $this->createLimitException($exception);
        }
    }
}
