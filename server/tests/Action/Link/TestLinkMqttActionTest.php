<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Tests\Mock\MqttClientSpy;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/mqtt/test`.
 */
final class TestLinkMqttActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array OWNER_SERVER = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Decodes the last response.
     *
     * @return array<string, mixed>
     */
    private function getResponseContent(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Writes the URL and the failures of the MQTT broker of `test1` in the database.
     */
    private function setBroker(string $url, int $failures): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $broker = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey->mqttBroker;
        $broker->url = $url;
        $broker->failures = $failures;
        $entityManager->flush();
    }

    public function testMqttOfLinkWithoutBroker(): void
    {
        $this->client->request('POST', '/v1/link/test4/mqtt/test', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertErrorBody(
            '{"code":400,"message":"This short link has no MQTT broker."}',
            $this->client->getResponse()->getContent()
        );
    }

    public function testMqttDelivered(): void
    {
        $this->setBroker('mqtts://' . self::LINK_BROKER, 10);

        $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);

        self::assertResponseIsSuccessful();

        $content = $this->getResponseContent();

        self::assertTrue($content['delivered']);
        self::assertTrue($content['mqtt']['enabled']);
        self::assertArrayNotHasKey('password', $content['mqtt']);
        self::assertSame(['raven/test1/ping'], self::getMqttTopics(self::LINK_BROKER));
    }

    public function testMqttUnreachable(): void
    {
        $this->setBroker('mqtts://' . MqttClientSpy::UNREACHABLE_HOST, 10);

        $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);

        self::assertResponseIsSuccessful();
        self::assertFalse($this->getResponseContent()['delivered']);
        self::assertFalse($this->getResponseContent()['mqtt']['enabled']);

        for ($ping = 0; $ping < 4; $ping++) {
            $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);
        }

        $this->client->request('POST', '/v1/link/test1/mqtt/test', server: self::OWNER_SERVER);

        self::assertResponseStatusCodeSame(Response::HTTP_TOO_MANY_REQUESTS);
    }
}
