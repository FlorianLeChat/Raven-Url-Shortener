<?php

namespace App\Tests;

use Symfony\Component\Process\Process;
use App\Tests\Mock\MqttClientSpyFactory;
use App\Tests\Mock\HttpClientResponseFactory;
use App\Infrastructure\Notifier\MqttClientFactory;
use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Helpers shared by the tests.
 */
trait TestHelperTrait
{
    /**
     * Webhook of the operator in the test environment (see `phpunit.xml`).
     */
    protected const string OPERATOR_WEBHOOK = 'https://operator.example.com/webhook';

    /**
     * Webhook of `link1` in the fixtures.
     */
    protected const string LINK_WEBHOOK = 'https://webhook.example.com/link1';

    /**
     * MQTT broker of the operator in the test environment (`ADMIN_MQTT_HOST` of `.env`).
     */
    protected const string OPERATOR_BROKER = 'mosquitto';

    /**
     * MQTT broker of `link1` in the fixtures.
     */
    protected const string LINK_BROKER = 'broker.example.com';

    /**
     * Reloads the fixtures in the test database, in a child process.
     */
    protected static function loadFixtures(string $projectDir): void
    {
        $php = new PhpExecutableFinder();
        $process = new Process([
            $php->find(),
            sprintf('%s/bin/console', $projectDir),
            'doctrine:fixtures:load',
            '--env=test',
            '--no-interaction'
        ]);

        $process->disableOutput();
        $process->mustRun();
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
     *  by default (`ADMIN_MQTT_HOST`).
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
