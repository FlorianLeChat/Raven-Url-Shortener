<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Link\Entity\Link;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/api-key/detach`.
 *
 * @author Claude
 */
final class DetachLinkActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array OWNER_HEADERS = [
        'HTTP_Authorization' => 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28='
    ];

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Reads the options of the link the API last answered.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function readOptions(): array
    {
        $content = (string) $this->client->getResponse()->getContent();

        return json_decode($content, true, flags: JSON_THROW_ON_ERROR)['options'];
    }

    /**
     * Puts `test4` on the key of `test1`.
     *
     * @author Claude
     */
    private static function shareKey(): void
    {
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $repository = $entityManager->getRepository(Link::class);
        $repository->findOneBy(['slug' => 'test4'])->apiKey = $repository->findOneBy(['slug' => 'test1'])->apiKey;
        $entityManager->flush();
    }

    public function testDetachLinkRefused(): void
    {
        $this->client->request('POST', '/v1/link/test1/api-key/detach');
        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        $this->client->request('POST', '/v1/link/test4/api-key/detach', server: self::ADMIN_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('POST', '/v1/link/test1/api-key/detach', server: self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(
            '{"code":409,"message":"This management key manages this short link only. Replace it to get a new one."}',
            (string) $this->client->getResponse()->getContent()
        );
    }

    public function testDetachLinkWithSuccess(): void
    {
        self::shareKey();

        $this->client->request('POST', '/v1/link/test4/api-key/detach', server: self::OWNER_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $options = $this->readOptions();

        self::assertMatchesRegularExpression('/^.{43}=$/', $options['apiKey']);
        self::assertNull($options['webhook']);
        self::assertNull($options['mqtt']);
        self::assertSame('test4', self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['link']['slug']);

        $this->client->request('GET', '/v1/link/test4/manage', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('GET', '/v1/link/test4/manage', server: [
            'HTTP_Authorization' => 'Bearer ' . $options['apiKey']
        ]);
        self::assertResponseIsSuccessful();
        self::assertNull($this->readOptions()['apiKey']);

        $this->client->request('GET', '/v1/link/test1/manage', server: self::OWNER_HEADERS);
        self::assertResponseIsSuccessful();
    }

    public function testChangesOfASharedKey(): void
    {
        self::shareKey();

        $this->client->request('POST', '/v1/link/test1/id/regenerate', server: self::OWNER_HEADERS);
        self::assertResponseIsSuccessful();

        $withoutKey = ['options' => ['apiManagement' => false]];

        $this->client->request('PUT', '/v1/link/test1', $withoutKey, server: self::OWNER_HEADERS);
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/v1/link/test1/manage', server: self::OWNER_HEADERS);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/v1/link/test4/api-key/rotate', server: self::OWNER_HEADERS);
        self::assertResponseIsSuccessful();
        self::assertSame(self::LINK_WEBHOOK, $this->readOptions()['webhook']['url']);
    }
}
