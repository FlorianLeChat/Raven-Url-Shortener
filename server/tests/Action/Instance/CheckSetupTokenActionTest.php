<?php

declare(strict_types=1);

namespace App\Tests\Action\Instance;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Domain\Instance\Service\InstanceSetupService;

/**
 * Tests of `POST /v1/instance/setup-token`.
 *
 * @author Claude
 */
final class CheckSetupTokenActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string INVALID_TOKEN = '{"code":403,"message":"The setup token is wrong or expired. Ask the server '
        . 'for a new one with \"php bin/console app:setup-token\"."}';

    private const string ALREADY_INITIALIZED = '{"code":409,"message":"This instance is already set up: an '
        . 'administrator key is active."}';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Checks the token and answers the body of the response.
     *
     * @author Claude
     */
    private function checkToken(string $token): string
    {
        $this->client->request('POST', '/v1/instance/setup-token', server: self::JSON_HEADERS, content: json_encode(
            ['token' => $token],
            JSON_THROW_ON_ERROR
        ));

        return (string) $this->client->getResponse()->getContent();
    }

    public function testCheckSetupToken(): void
    {
        $this->checkToken('');

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertErrorBody(self::ALREADY_INITIALIZED, $this->checkToken('any-token'));
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);

        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $entityManager->getRepository(AccessKey::class)->findOneBy(['name' => 'admin'])->revokedAt =
            new DateTimeImmutable();
        $entityManager->flush();

        self::assertErrorBody(self::INVALID_TOKEN, $this->checkToken('never-issued'));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $token = self::getContainer()->get(InstanceSetupService::class)->issueSetupToken();

        $this->checkToken('wrong-token');

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        self::assertSame('', $this->checkToken($token));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        $this->checkToken($token);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->setupToken->expiresAt = new DateTimeImmutable('-1 minute');
        });

        self::assertErrorBody(self::INVALID_TOKEN, $this->checkToken($token));
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
