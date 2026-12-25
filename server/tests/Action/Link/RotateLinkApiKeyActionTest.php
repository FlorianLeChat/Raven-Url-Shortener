<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateInterval;
use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Responder\DomainExceptionMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/api-key/rotate`.
 */
final class RotateLinkApiKeyActionTest extends WebTestCase
{
    use TestHelperTrait;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    public function testRotateApiKeyWithInvalidApiKey(): void
    {
        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => 'Bearer i8tyoJjI3PUw+cqLdLCGipV6IPodANondBSqBkPzhfo='
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody('{"code":403,"message":"This key is not valid. Check it and try again."}', $this->client->getResponse()->getContent());
    }

    public function testRotateApiKeyOfLinkWithoutApiKey(): void
    {
        $this->client->request('POST', '/v1/link/test4/api-key/rotate', server: [
            'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertErrorBody('{"code":400,"message":"This short link has no management key."}', $this->client->getResponse()->getContent());
    }

    public function testRotateApiKeyWithSuccess(): void
    {
        $formerKey = '7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=';

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => sprintf('Bearer %s', $formerKey)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode($this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $newKey = $body['options']['apiKey'];

        self::assertIsString($newKey);
        self::assertNotSame($formerKey, $newKey);
        self::assertSame(self::LINK_WEBHOOK, $body['options']['webhook']['url']);
        self::assertSame(['link.updated'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['options.apiKey']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => sprintf('Bearer %s', $formerKey)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: [
            'HTTP_Authorization' => sprintf('Bearer %s', $newKey)
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    /**
     * Moves the expiration date of the key of `test1`, read again from the container of the current kernel.
     *
     * @author Claude
     */
    private function expireApiKey(string $expiresAt): DateTimeImmutable
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $apiKey = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test1'])->apiKey;
        $apiKey->expiresAt = new DateTimeImmutable($expiresAt);
        $entityManager->flush();

        return $apiKey->getRotationDeadline(new DateInterval('P30D'));
    }

    public function testRotateExpiredApiKey(): void
    {
        $authorization = ['HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='];
        $this->expireApiKey('-31 days');

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: $authorization);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertResponseNotHasHeader(DomainExceptionMapper::ROTATION_DEADLINE_HEADER);
        self::assertErrorBody('{"code":403,"message":"This management key has expired and can no longer be replaced, so its links can no longer be managed."}', $this->client->getResponse()->getContent());

        $deadline = $this->expireApiKey('-10 days');

        $this->client->request('GET', '/v1/link/test1/manage', server: $authorization);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertResponseHeaderSame(DomainExceptionMapper::ROTATION_DEADLINE_HEADER, $deadline->format(DATE_ATOM));

        $this->client->request('POST', '/v1/link/test1/api-key/rotate', server: $authorization);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }
}
