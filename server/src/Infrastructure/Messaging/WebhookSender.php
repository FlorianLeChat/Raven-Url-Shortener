<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use Psr\Log\LoggerInterface;
use App\Domain\Link\Enum\WebhookFormat;
use Symfony\Component\Stopwatch\Stopwatch;
use App\Domain\Link\ValueObject\WebhookPing;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/**
 * Sends an event to a webhook: a `POST` request with the body of its format (see WebhookPayloadFactory). The JSON body
 *  of a generic webhook is signed with its secret: the receiver computes the HMAC-SHA256 of
 *  `<X-RVN-Timestamp>.<body>` with the secret, compares it with `X-RVN-Signature`, and refuses a
 *  timestamp too old to stop a replayed request.
 * A request gets 3 seconds and follows no redirection: a redirection could lead the request to an endpoint
 *  that was never checked. Each failed attempt is logged at `warning` (see LinkEventDeliveryHandler for the retries),
 *  a delivery at `debug`, with its status and duration. The logs name the host of the endpoint only: its path
 *  or query may carry a token.
 * The webhook of a link goes through the HTTP client refusing private network addresses
 *  (see `config/services.php`); the operator one goes through the bare transport, since the operator
 *  chose its address.
 * A new webhook of a link is verified first: a generic one must answer `link.ping` with the challenge of the ping,
 *  proving the endpoint accepts the events and is not someone else's address, and the webhook of a service must
 *  accept the message as that service does.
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

    /**
     * Bytes of the body read from ntfy, whose answer repeats the whole message, its characters escaped.
     *
     * @author Claude
     */
    private const int MAX_NTFY_LENGTH = 32768;

    public function __construct(
        private LoggerInterface $logger,
        private HttpClientInterface $httpClient,
        private HttpClientInterface $operatorHttpClient,
        private WebhookPayloadFactory $payloadFactory
    ) {
    }

    /**
     * Builds the headers of a generic request: the event, its identifier, the number of the attempt, the deployment
     *  it comes from, the timestamp and the signature, left out when the webhook has no secret. The signature covers
     *  the body only: a receiver trusts the `environment` field of the body rather than `X-RVN-Environment`.
     *
     * @return array<string, string>
     */
    private function createHeaders(WebhookTarget $target, LinkEventMessage $message, string $body, int $attempt): array
    {
        $timestamp = (string) time();
        $headers = [
            'X-RVN-Event' => $message->event->value,
            'X-RVN-Delivery' => $message->id->toRfc4122(),
            'X-RVN-Delivery-Attempt' => (string) $attempt,
            'X-RVN-Environment' => $message->environment,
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
    private function request(WebhookTarget $target, LinkEventMessage $message, int $attempt = 1): ResponseInterface
    {
        $payload = $this->payloadFactory->create($target, $message);
        $headers = $payload->headers;

        if ($target->format === WebhookFormat::Generic) {
            $headers += $this->createHeaders($target, $message, $payload->body, $attempt);
        }

        return $this->getClient($target)->request('POST', $target->url, [
            'body' => $payload->body,
            'headers' => $headers + ['User-Agent' => 'Raven-Url-Shortener-Webhook']
        ] + self::REQUEST_OPTIONS);
    }

    /**
     * Reads the start of the body, then drops the rest of the download.
     * @throws ExceptionInterface
     */
    private function readBodyStart(WebhookTarget $target, ResponseInterface $response): string
    {
        $body = '';
        $maxLength = $target->format === WebhookFormat::Ntfy ? self::MAX_NTFY_LENGTH : self::MAX_CHALLENGE_LENGTH;

        foreach ($this->getClient($target)->stream($response) as $chunk) {
            $body .= $chunk->getContent();

            if (strlen($body) >= $maxLength) {
                break;
            }
        }

        return substr($body, 0, $maxLength);
    }

    /**
     * Tells whether ntfy published the message holding the challenge: its answer describes the message.
     *
     * @author Claude
     */
    private static function isNtfyAnswer(string $body, string $challenge): bool
    {
        $answer = json_decode($body, true);
        $text = is_array($answer) && ($answer['event'] ?? null) === 'message' ? $answer['message'] ?? null : null;

        return is_string($text) && str_starts_with($text, $challenge);
    }

    /**
     * Tells whether the body of a 2xx answer proves the endpoint is what its format says: the challenge as the whole
     *  body, surrounding spaces aside, the message ntfy published, or the `ok` of Mattermost. Discord, Slack and Teams
     *  are known by their address (see WebhookFormat::accepts()).
     *
     * @author Claude
     */
    private static function isVerified(WebhookFormat $format, string $body, string $challenge): bool
    {
        return match ($format) {
            WebhookFormat::Generic => trim($body) === $challenge,
            WebhookFormat::Ntfy => self::isNtfyAnswer($body, $challenge),
            WebhookFormat::Mattermost => trim($body) === 'ok',
            WebhookFormat::Discord, WebhookFormat::Slack, WebhookFormat::Teams => true
        };
    }

    /**
     * Sends the verification ping and tells whether the endpoint answered with a 2xx status and the body its format
     *  expects.
     */
    public function verify(WebhookTarget $target, LinkEventMessage $message, string $challenge): bool
    {
        try {
            $response = $this->request($target, $message);
            $isSuccessful = WebhookPing::isSuccessful($response->getStatusCode());
            $body = $isSuccessful ? $this->readBodyStart($target, $response) : '';
            $response->cancel();
        } catch (ExceptionInterface) {
            return false;
        }

        return $isSuccessful && self::isVerified($target->format, $body, $challenge);
    }

    /**
     * Sends the event and waits for the answer.
     *
     * @param int $attempt Number of the attempt, 1 for the first one (see DeliveryAttemptMiddleware).
     * @return int|null Status code of the answer, null when the endpoint could not be reached.
     */
    public function send(WebhookTarget $target, LinkEventMessage $message, int $attempt = 1): ?int
    {
        $timer = new Stopwatch(true)->start('webhook');
        $context = ['host' => $target->getHost(), 'event' => $message->event->value];

        try {
            $response = $this->request($target, $message, $attempt);
            $statusCode = $response->getStatusCode();
            $response->cancel();
        } catch (ExceptionInterface $exception) {
            $this->logger->warning('Webhook {host} unreachable for {event}: {message}', $context + [
                'message' => $exception->getMessage(),
                'duration_ms' => $timer->getDuration()
            ]);

            return null;
        }

        $context += ['status' => $statusCode, 'duration_ms' => $timer->getDuration()];

        if (WebhookPing::isSuccessful($statusCode)) {
            $this->logger->debug('Webhook {host} answered {status} to {event}.', $context);
        } else {
            $this->logger->warning('Webhook {host} answered {status} to {event}.', $context);
        }

        return $statusCode;
    }
}
