<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Fixture;

use DateTimeImmutable;
use App\Domain\Link\Entity\Link;
use App\Domain\Shared\SecretKey;
use App\Domain\Link\Enum\LinkEvent;
use App\Domain\Link\Entity\LinkApiKey;
use App\Domain\Link\Entity\LinkWebhook;
use Doctrine\Persistence\ObjectManager;
use App\Domain\Link\Entity\LinkMqttBroker;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;

/**
 * API keys of the test links, valid for three months. Tests send the clear values hashed here, and move the expiration
 *  date of a key themselves to reach an expired one.
 * The key of `link1` holds a webhook and an MQTT broker subscribed to every event a creator can pick.
 *
 * @author Florian Trayon
 */
final class LinkApiKeyFixture extends Fixture implements DependentFixtureInterface
{
    /**
     * Expiration date shared by every key, three months ahead as for a new key.
     *
     * @author Florian Trayon
     */
    private function getExpiresAt(): DateTimeImmutable
    {
        return new DateTimeImmutable('+3 months');
    }

    /**
     * Webhook of `link1`, whose host answers every request with a 200 status, signing with `webhook_secret`.
     */
    private function createWebhook(): LinkWebhook
    {
        $webhook = new LinkWebhook();
        $webhook->url = 'https://webhook.example.com/link1';
        $webhook->secret = 'webhook_secret';
        $webhook->events = LinkEvent::toValues([]);

        return $webhook;
    }

    /**
     * MQTT broker of `link1`, on the `raven/test1` topic.
     */
    private function createMqttBroker(): LinkMqttBroker
    {
        $broker = new LinkMqttBroker();
        $broker->url = 'mqtts://broker.example.com';
        $broker->topic = 'raven/test1';
        $broker->username = 'user';
        $broker->password = 'password';
        $broker->events = LinkEvent::toValues([]);

        return $broker;
    }

    /**
     * Key of `link1`, the link every successful update and deletion goes through, with its webhook and its broker.
     *
     * @author Florian Trayon
     */
    private function createApiKeyWithoutIssue(): LinkApiKey
    {
        $apiKey = new LinkApiKey();
        $apiKey->key = SecretKey::hash('7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=');
        $apiKey->expiresAt = $this->getExpiresAt();
        $apiKey->webhook = $this->createWebhook();
        $apiKey->mqttBroker = $this->createMqttBroker();

        $this->getReference("link1", Link::class)->apiKey = $apiKey;

        return $apiKey;
    }

    /**
     * Key of `link2`, the disabled link.
     *
     * @author Florian Trayon
     */
    private function createDisabledApiKey(): LinkApiKey
    {
        $apiKey = new LinkApiKey();
        $apiKey->key = SecretKey::hash('i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo=');
        $apiKey->expiresAt = $this->getExpiresAt();

        $this->getReference("link2", Link::class)->apiKey = $apiKey;

        return $apiKey;
    }

    /**
     * Key of `link3`, the reported link.
     *
     * @author Florian Trayon
     */
    private function createReportedApiKey(): LinkApiKey
    {
        $apiKey = new LinkApiKey();
        $apiKey->key = SecretKey::hash('wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI=');
        $apiKey->expiresAt = $this->getExpiresAt();

        $this->getReference("link3", Link::class)->apiKey = $apiKey;

        return $apiKey;
    }

    /**
     * Saves the three keys.
     *
     * @author Florian Trayon
     */
    public function load(ObjectManager $manager): void
    {
        $manager->persist($this->createApiKeyWithoutIssue());
        $manager->persist($this->createDisabledApiKey());
        $manager->persist($this->createReportedApiKey());
        $manager->flush();
    }

    /**
     * The keys need the links of LinkFixture.
     *
     * @author Florian Trayon
     */
    public function getDependencies(): array
    {
        return [
            LinkFixture::class
        ];
    }
}
