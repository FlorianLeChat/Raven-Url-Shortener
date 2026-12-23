<?php

declare(strict_types=1);

namespace App\Tests;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Process\Process;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Component\Process\PhpExecutableFinder;
use App\Infrastructure\Messaging\MqttClientFactory;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Persistence\Fixture\InstanceSettingsFixture;

/**
 * Helpers shared by the tests.
 */
trait TestHelperTrait
{
    /**
     * Webhook of the operator in the fixtures.
     */
    protected const string OPERATOR_WEBHOOK = InstanceSettingsFixture::OPERATOR_WEBHOOK;

    /**
     * Webhook of `link1` in the fixtures.
     */
    protected const string LINK_WEBHOOK = 'https://webhook.example.com/link1';

    /**
     * MQTT broker of the operator in the fixtures.
     */
    protected const string OPERATOR_BROKER = InstanceSettingsFixture::OPERATOR_BROKER;

    /**
     * MQTT broker of `link1` in the fixtures.
     */
    protected const string LINK_BROKER = 'broker.example.com';

    /**
     * Header of a JSON request body: without it, the API refuses the body (see `#[MapRequestPayload]`).
     */
    protected const array JSON_HEADERS = ['CONTENT_TYPE' => 'application/json'];

    /**
     * Header of a form request body. The test client only adds it itself to a `POST`, `PUT` or `DELETE`.
     */
    protected const array FORM_HEADERS = ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'];

    /**
     * Compares an error body with the expected one, once its `requestId` is checked: 24 hexadecimal characters,
     *  drawn for each request.
     */
    protected static function assertErrorBody(string $expected, string $actual): void
    {
        $body = json_decode($actual, true, flags: JSON_THROW_ON_ERROR);

        self::assertIsArray($body);
        self::assertMatchesRegularExpression('/^[0-9a-f]{24}$/', $body['requestId'] ?? '');

        unset($body['requestId']);

        self::assertJsonStringEqualsJsonString($expected, (string) json_encode($body));
    }

    /**
     * Reloads the fixtures in the test database, in a child process, and empties the pools of the rate limiters:
     *  the fixtures keep their identifiers, so the wrong passwords of a test would lock a link for the next ones.
     */
    protected static function loadFixtures(string $projectDir): void
    {
        foreach (['cache.rate_limiter', 'cache.link_password_limiter'] as $poolId) {
            /** @var CacheItemPoolInterface $limiterPool */
            $limiterPool = self::getContainer()->get($poolId);
            $limiterPool->clear();
        }

        $php = new PhpExecutableFinder();
        $process = new Process([
            $php->find(),
            sprintf('%s/bin/console', $projectDir),
            'doctrine:fixtures:load',
            '--env=phpunit',
            '--no-interaction'
        ]);

        $process->disableOutput();
        $process->mustRun();
    }

    /**
     * Changes the settings of the instance in the test database, as the administrator would.
     *
     * @param callable(InstanceSettings): void $change
     */
    protected static function changeSettings(callable $change): void
    {
        /** @var InstanceSettingsRepository $repository */
        $repository = self::getContainer()->get(InstanceSettingsRepository::class);
        $settings = $repository->get();

        $change($settings);
        $repository->save($settings);
    }

    /**
     * Turns SMTP on, the administrator receiving the summaries at `$address`, or off.
     */
    protected static function changeSmtp(bool $isEnabled, string $address = 'admin@domain.com'): void
    {
        self::changeSettings(static function (InstanceSettings $settings) use ($isEnabled, $address): void {
            $settings->smtp->enabled = $isEnabled;
            $settings->smtp->host = 'smtp.example.com';
            $settings->smtp->username = $address;
        });
    }

    /**
     * Turns the Google Safe Browsing check on.
     *
     * @author Claude
     */
    protected static function changeSafeBrowsing(bool $blockWhenUnavailable = true): void
    {
        self::changeSettings(static function (InstanceSettings $settings) use ($blockWhenUnavailable): void {
            $settings->links->safeBrowsing->enabled = true;
            $settings->links->safeBrowsing->apiKey = 'google-api-key';
            $settings->links->safeBrowsing->blockWhenUnavailable = $blockWhenUnavailable;
        });
    }

    /**
     * Requests the container sent to the webhook at `$url`, in order, each with its decoded body
     *  and its headers as `Name: value` lines.
     *
     * @return array<int, array{body: array<string, mixed>, headers: string[]}>
     */
    protected static function getWebhookRequests(string $url): array
    {
        /** @var HttpClientResponseFactory $factory */
        $factory = self::getContainer()->get(HttpClientResponseFactory::class);
        $requests = [];

        foreach ($factory->requests as $request) {
            if ($request['url'] === $url) {
                $requests[] = [
                    'body' => json_decode($request['options']['body'], true, flags: JSON_THROW_ON_ERROR),
                    'headers' => $request['options']['headers']
                ];
            }
        }

        return $requests;
    }

    /**
     * Names of the events the container sent to the webhook at `$url`, in order.
     *
     * @return string[]
     */
    protected static function getWebhookEvents(string $url): array
    {
        $requests = self::getWebhookRequests($url);

        return array_map(static fn (array $request): string => $request['body']['event'], $requests);
    }

    /**
     * Topics the container published on the MQTT brokers of the host, in order: the operator broker
     *  by default.
     *
     * @return string[]
     */
    protected static function getMqttTopics(string $host = self::OPERATOR_BROKER): array
    {
        /** @var MqttClientSpyFactory $factory */
        $factory = self::getContainer()->get(MqttClientFactory::class);

        return $factory->getTopics($host);
    }
}
