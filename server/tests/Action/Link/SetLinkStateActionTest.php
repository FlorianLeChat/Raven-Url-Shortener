<?php

declare(strict_types=1);

namespace App\Tests\Action\Link;

use App\Tests\TestHelperTrait;
use App\Domain\Report\Entity\Report;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/link/{id|slug}/enable` and `POST /v1/link/{id|slug}/disable`.
 *
 * @author Claude
 */
final class SetLinkStateActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string LINK1_AUTHORIZATION = 'Bearer 7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=';

    private const string LINK3_AUTHORIZATION = 'Bearer wJY8ad9DVlKD+Sn4/ZjBALwI+qcFebozUFZnb2EFfBI=';

    private const string ADMIN_AUTHORIZATION = 'Bearer ' . AccessKeyFixture::ADMIN_KEY;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Sends the change of state with the `Authorization` header and answers the decoded body.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function setState(string $identifier, string $state, string $authorization): array
    {
        $this->client->request('POST', sprintf('/v1/link/%s/%s', $identifier, $state), server: [
            'HTTP_Authorization' => $authorization
        ]);

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    /**
     * Accepts the report of ReportFixture, against `test3`, as the administrator: the link is then disabled.
     *
     * @author Claude
     */
    private function acceptFixtureReport(): void
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $report = $entityManager->getRepository(Report::class)->findOneBy(['email' => 'johndoe@domain.com']);

        $this->client->request('PATCH', '/v1/report/' . $report?->id, ['status' => 'accepted'], server: [
            'HTTP_Authorization' => self::ADMIN_AUTHORIZATION
        ] + self::FORM_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    public function testDisableAndEnableLinkWithSuccess(): void
    {
        $body = $this->setState('test1', 'disable', self::LINK1_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertFalse($body['enabled']);
        self::assertNotNull($body['updatedAt']);

        $this->setState('test1', 'disable', self::LINK1_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        $body = $this->setState('test1', 'enable', self::LINK1_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($body['enabled']);
        self::assertSame(['link.updated'], self::getWebhookEvents(self::LINK_WEBHOOK));
        self::assertSame(['fields' => ['enabled']], self::getWebhookRequests(self::LINK_WEBHOOK)[0]['body']['data']);
    }

    public function testEnableOrDeleteLinkDisabledAfterReview(): void
    {
        $body = $this->setState('test3', 'disable', self::LINK3_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('was reported', (string) $body['message']);

        $this->acceptFixtureReport();

        $body = $this->setState('test3', 'enable', self::LINK3_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame('An administrator disabled this short link. Only an administrator can enable or delete it.', $body['message']);

        $this->client->request('DELETE', '/v1/link/test3', server: ['HTTP_Authorization' => self::LINK3_AUTHORIZATION]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertStringContainsString('Only an administrator', (string) $this->client->getResponse()->getContent());

        $body = $this->setState('test3', 'enable', self::ADMIN_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertTrue($body['enabled']);
    }

    public function testEnableOrDeleteLinkDisabledByAdmin(): void
    {
        $events = [];

        foreach ([self::LINK1_AUTHORIZATION, self::ADMIN_AUTHORIZATION, self::LINK1_AUTHORIZATION] as $authorization) {
            $this->setState('test1', 'disable', $authorization);

            self::assertResponseStatusCodeSame(Response::HTTP_OK);

            $events[] = self::getWebhookEvents(self::LINK_WEBHOOK);
        }

        self::assertSame([['link.updated'], [], []], $events);

        $this->setState('test1', 'enable', self::LINK1_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('DELETE', '/v1/link/test1', server: ['HTTP_Authorization' => self::LINK1_AUTHORIZATION]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->setState('test1', 'enable', self::ADMIN_AUTHORIZATION);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);

        foreach (['disable', 'enable'] as $state) {
            $this->setState('test1', $state, self::LINK1_AUTHORIZATION);

            self::assertResponseStatusCodeSame(Response::HTTP_OK);
        }
    }
}
