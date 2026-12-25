<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use DateInterval;
use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use App\Domain\Link\Entity\LinkApiKey;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\Link\Factory\LinkApiKeyFactory;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/api-key/attach`, `test4` having no key and `test1` the one with a webhook and a
 *  broker.
 *
 * @author Claude
 */
final class AttachLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string OWNER_KEY = '7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=';

    private const array OWNER_HEADERS = ['HTTP_Authorization' => 'Bearer ' . self::OWNER_KEY];

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Gives `test4` a key of its own, whose clear value is answered.
     *
     * @author Claude
     */
    private function createTargetKey(string $expiresAt = '+1 month'): string
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $apiKey = LinkApiKeyFactory::create(new DateInterval('P3M'));
        $apiKey->expiresAt = new DateTimeImmutable($expiresAt);
        $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test4'])->apiKey = $apiKey;
        $entityManager->flush();
        $entityManager->clear();

        return (string) $apiKey->plainKey;
    }

    /**
     * Moves a link to the key.
     *
     * @param array<string, string> $server
     *
     * @author Claude
     */
    private function attach(string $slug, string $apiKey, array $server): void
    {
        $path = sprintf('/v1/link/%s/api-key/attach', $slug);

        $this->client->request('POST', $path, ['apiKey' => $apiKey], server: $server);
    }

    public function testAttachLinkRefused(): void
    {
        $targetKey = $this->createTargetKey('-1 day');

        $this->attach('test1', $targetKey, []);
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->attach('test1', $targetKey, ['HTTP_Authorization' => 'Bearer ' . $targetKey]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        foreach (['', 'not-a-key', 'wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI0'] as $unknownKey) {
            $this->attach('test1', $unknownKey, self::OWNER_HEADERS);

            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
            self::assertStringContainsString(
                'INVALID_API_KEY_ERROR',
                (string) $this->client->getResponse()->getContent()
            );
        }

        $this->attach('test1', $targetKey, self::OWNER_HEADERS);

        $content = (string) $this->client->getResponse()->getContent();

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertStringContainsString('EXPIRED_API_KEY_ERROR', $content);
        self::assertStringNotContainsString($targetKey, $content);

        $this->attach('test1', self::OWNER_KEY, self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"This short link already has this management key."}',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testAttachLinkToAFullKey(): void
    {
        $targetKey = $this->createTargetKey();
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->maxLinksPerKey = 1;
        });

        $this->attach('test1', $targetKey, self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"This management key already manages 1 short links, '
            . 'the most this instance allows."}',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testAttachLinkWithSuccess(): void
    {
        $targetKey = $this->createTargetKey();

        $this->attach('test1', $targetKey, self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame('test1', $body['slug']);
        self::assertNull($body['options']['apiKey']);
        self::assertNull($body['options']['webhook']);
        self::assertNull($body['options']['mqtt']);
        self::assertSame(['link.updated'], self::getWebhookEvents(self::LINK_WEBHOOK));

        $request = self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body'];

        self::assertSame('test1', $request['link']['slug']);
        self::assertSame(['fields' => ['options.apiKey']], $request['data']);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();
        $target = $entityManager->getRepository(Link::class)->findOneBy(['slug' => 'test4'])->apiKey;

        self::assertEqualsCanonicalizing(['test1', 'test4'], $target->getSlugs());
        self::assertCount(3, $entityManager->getRepository(LinkApiKey::class)->findAll());
        self::assertSame(0, (int) $entityManager->getConnection()->fetchOne('SELECT COUNT(*) FROM link_webhook'));

        $this->client->request('GET', '/v1/link/test1/manage', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/v1/link/test1/manage', server: [
            'HTTP_Authorization' => 'Bearer ' . $targetKey
        ]);
        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testAttachLinkWithoutKeyAsAdministrator(): void
    {
        $this->attach('test4', self::OWNER_KEY, self::ADMIN_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);

        self::assertSame(self::LINK_WEBHOOK, $body['options']['webhook']['url']);

        $this->client->request('DELETE', '/v1/link/test1', server: self::OWNER_HEADERS);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/v1/link/test4/manage', server: self::OWNER_HEADERS);
        self::assertResponseIsSuccessful();
    }
}
