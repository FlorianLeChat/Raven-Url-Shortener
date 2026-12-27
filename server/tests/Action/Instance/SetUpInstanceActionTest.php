<?php

declare(strict_types=1);

namespace App\Tests\Action\Instance;

use DateTimeImmutable;
use App\Tests\TestHelperTrait;
use Doctrine\ORM\EntityManagerInterface;
use App\Domain\AccessKey\Entity\AccessKey;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\HttpFoundation\Response;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;

/**
 * Tests of `POST /v1/instance/setup` and of the `app:setup-token` command that issues its token.
 *
 * @author Claude
 */
final class SetUpInstanceActionTest extends WebTestCase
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
     * Sends the setup request and decodes its answer.
     *
     * @param array<string, mixed> $body
     * @return array<mixed>
     *
     * @author Claude
     */
    private function setUpInstance(array $body): array
    {
        $this->client->request('POST', '/v1/instance/setup', server: self::JSON_HEADERS, content: json_encode(
            $body,
            JSON_THROW_ON_ERROR
        ));

        /** @var array<mixed> */
        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Runs `app:setup-token` and answers its tester.
     *
     * @author Claude
     */
    private function runSetupTokenCommand(): CommandTester
    {
        $tester = new CommandTester(new Application($this->client->getKernel())->find('app:setup-token'));
        $tester->execute([]);

        return $tester;
    }

    /**
     * Brings the instance of the fixtures back to a new one by revoking its only administrator key.
     *
     * @author Claude
     */
    private function clearSetup(): void
    {
        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $adminKey = $entityManager->getRepository(AccessKey::class)->findOneBy(['name' => 'admin']);

        self::assertInstanceOf(AccessKey::class, $adminKey);

        $adminKey->revokedAt = new DateTimeImmutable();
        $entityManager->flush();
    }

    public function testSetUpInstance(): void
    {
        $this->setUpInstance(['token' => 'any-token']);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertErrorBody(self::ALREADY_INITIALIZED, (string) $this->client->getResponse()->getContent());
        self::assertSame(Command::FAILURE, $this->runSetupTokenCommand()->getStatusCode());

        $this->clearSetup();
        $this->client->request('GET', '/v1/instance');

        self::assertStringContainsString('"initialized":false', (string) $this->client->getResponse()->getContent());

        $this->setUpInstance(['token' => 'never-issued']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertErrorBody(self::INVALID_TOKEN, (string) $this->client->getResponse()->getContent());

        $tester = $this->runSetupTokenCommand();
        $tester->assertCommandIsSuccessful();

        self::assertStringContainsString('valid for 60 minutes', $tester->getDisplay());
        self::assertSame(1, preg_match('/^([A-Za-z0-9+\/]{43}=)\r?$/m', $tester->getDisplay(), $matches));

        $this->setUpInstance(['token' => 'wrong-token']);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        $settings = $entityManager->find(InstanceSettings::class, InstanceSettings::ID);
        $settings->smtp->host = 'smtp.example.com';
        $settings->smtp->password = 'smtp-password';
        $entityManager->flush();

        $this->setUpInstance([
            'token' => $matches[1],
            'smtp' => [
                'enabled' => true,
                'host' => 'smtp.other.example',
                'port' => 465,
                'username' => 'raven@example.com'
            ]
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/v1/instance');

        self::assertStringContainsString('"initialized":false', (string) $this->client->getResponse()->getContent());

        $setup = $this->setUpInstance([
            'token' => $matches[1],
            'linkCreation' => false,
            'frontendUrl' => 'https://raven.example.org',
            'captcha' => ['enabled' => true]
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        self::assertTrue($setup['initialized']);
        self::assertSame(
            ['linkCreation' => false, 'webhooks' => true, 'mqtt' => true, 'mcp' => true, 'expiration' => true],
            $setup['features']
        );
        self::assertIsString($setup['apiKey']);
        self::assertSame(['enabled' => true], $setup['captcha']);
        self::assertSame('https://raven.example.org', $setup['settings']['frontendUrl']);

        $this->client->request('GET', '/v1/instance', server: ['HTTP_Authorization' => 'Bearer ' . $setup['apiKey']]);

        self::assertStringContainsString('"admin":true', (string) $this->client->getResponse()->getContent());

        $this->setUpInstance(['token' => $matches[1]]);

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }
}
