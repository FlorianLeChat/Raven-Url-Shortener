<?php

namespace App\Infrastructure\Notifier;

use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Sends an event to a webhook: a `POST` request with the JSON body of the event, signed with the secret
 *  of the webhook. The receiver computes the HMAC-SHA256 of `<X-RVN-Timestamp>.<body>` with the secret,
 *  compares it with `X-RVN-Signature`, and refuses a timestamp too old to stop a replayed request.
 * A request gets 3 seconds and follows no redirection: a redirection could lead the request to an endpoint
 *  that was never checked. A failure is logged and never retried.
 * The webhook of a link goes through the HTTP client refusing private network addresses
 *  (see `config/services.php`); the operator one goes through the bare transport, since the operator
 *  chose its address.
 * A new webhook of a link is verified first: it must answer `link.ping` with the challenge of the ping,
 *  proving the endpoint accepts the events and is not someone else's address.
 */
final readonly class WebhookSender
{
    private const array REQUEST_OPTIONS = [
        'timeout' => 3,
        'max_duration' => 3,
        'max_redirects' => 0
    ];

    /**
     * Bytes of the body read to find the challenge: an answer holding it is far shorter.
     */
    private const int MAX_CHALLENGE_LENGTH = 256;

    public function __construct(
        private LoggerInterface $logger,
        private HttpClientInterface $httpClient,
        private HttpClientInterface $operatorHttpClient
    ) {
    }

    /**
     * Tells whether the endpoint accepted the event, with a 2xx status.
     */
    public static function isSuccessful(?int $statusCode): bool
    {
        return $statusCode !== null && $statusCode >= 200 && $statusCode < 300;
    }

    /**
     * Builds the headers of the request: the event, its identifier, the timestamp and the signature,
     *  left out when the webhook has no secret.
     *
     * @return array<string, string>
     */
    private function createHeaders(WebhookTarget $target, LinkEventMessage $message, string $body): array
    {
        $timestamp = (string) time();
        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'Raven-Url-Shortener-Webhook',
            'X-RVN-Event' => $message->event->value,
            'X-RVN-Delivery' => $message->id->toRfc4122(),
            'X-RVN-Timestamp' => $timestamp
        ];

        if ($target->secret !== '') {
            $headers['X-RVN-Signature'] = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $target->secret);
        }

        return $headers;
    }

    /**
     * Picks the HTTP client of the endpoint: the bare transport for the operator, the guarded client otherwise.
     */
    private function getClient(WebhookTarget $target): HttpClientInterface
    {
        return $target->isOperator() ? $this->operatorHttpClient : $this->httpClient;
    }

    /**
     * Starts the request of the event, without waiting for the answer.
     * @throws ExceptionInterface
     */
    private function request(WebhookTarget $target, LinkEventMessage $message): ResponseInterface
    {
        $body = $message->toJson();

        return $this->getClient($target)->request('POST', $target->url, [
            'body' => $body,
            'headers' => $this->createHeaders($target, $message, $body)
        ] + self::REQUEST_OPTIONS);
    }

    /**
     * Reads the start of the body, then drops the rest of the download.
     * @throws ExceptionInterface
     */
    private function readBodyStart(WebhookTarget $target, ResponseInterface $response): string
    {
        $body = '';

        foreach ($this->getClient($target)->stream($response) as $chunk) {
            $body .= $chunk->getContent();

            if (strlen($body) >= self::MAX_CHALLENGE_LENGTH) {
                break;
            }
        }

        return substr($body, 0, self::MAX_CHALLENGE_LENGTH);
    }

    /**
     * Sends the verification ping and tells whether the endpoint answered with a 2xx status and the challenge
     *  as its whole body, surrounding spaces aside.
     */
    public function verify(WebhookTarget $target, LinkEventMessage $message, string $challenge): bool
    {
        try {
            $response = $this->request($target, $message);
            $isSuccessful = self::isSuccessful($response->getStatusCode());
            $body = $isSuccessful ? $this->readBodyStart($target, $response) : '';
            $response->cancel();
        } catch (ExceptionInterface) {
            return false;
        }

        return $isSuccessful && trim($body) === $challenge;
    }

    /**
     * Sends the event and waits for the answer.
     *
     * @return int|null Status code of the answer, null when the endpoint could not be reached.
     */
    public function send(WebhookTarget $target, LinkEventMessage $message): ?int
    {
        try {
            $response = $this->request($target, $message);
            $statusCode = $response->getStatusCode();
            $response->cancel();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Webhook {url} unreachable for {event}: {message}', [
                'url' => $target->url,
                'event' => $message->event->value,
                'message' => $exception->getMessage()
            ]);

            return null;
        }

        if (!self::isSuccessful($statusCode)) {
            $this->logger->warning('Webhook {url} answered {status} to {event}.', [
                'url' => $target->url,
                'event' => $message->event->value,
                'status' => $statusCode
            ]);
        }

        return $statusCode;
    }
}
