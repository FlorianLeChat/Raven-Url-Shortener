<?php

declare(strict_types=1);

namespace App\Tests\Action\Instance;

use App\Tests\TestHelperTrait;
use Symfony\Component\Mime\Email;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/instance/test-email`, the transport of the mailer replaced by a double.
 *
 * @author Claude
 */
final class SendTestEmailActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_SERVER = [
        'HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY
    ] + self::JSON_HEADERS;

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();
        $this->client->disableReboot();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Asks for a test email to the address and answers the body of the response.
     *
     * @param array<string, string> $server
     *
     * @author Claude
     */
    private function sendTestEmail(string $email, array $server = self::ADMIN_SERVER): string
    {
        $this->client->request('POST', '/v1/instance/test-email', server: $server, content: json_encode(
            ['email' => $email],
            JSON_THROW_ON_ERROR
        ));

        return (string) $this->client->getResponse()->getContent();
    }

    public function testSendTestEmail(): void
    {
        $emails = [];
        $transport = $this->createStub(TransportInterface::class);
        $transport->method('send')->willReturnCallback(static function (Email $email) use (&$emails): null {
            $emails[] = $email;

            return count($emails) === 1 ? null : throw new TransportException('535 smtp.example.com refused admin');
        });
        self::getContainer()->set(TransportInterface::class, $transport);

        $this->sendTestEmail('jane.doe@domain.com', self::JSON_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);

        foreach (['', 'jane.doe', str_repeat('a', 60) . '@' . str_repeat('b', 40) . '.com'] as $invalidEmail) {
            self::assertStringContainsString('"errors":{"email":', $this->sendTestEmail($invalidEmail));
            self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        }

        self::assertErrorBody(
            '{"code":409,"message":"No mail server is turned on for this instance. Save the mail server settings '
            . 'first, then send the test again."}',
            $this->sendTestEmail('jane.doe@domain.com')
        );
        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);

        self::changeSmtp(true);

        self::assertSame('', $this->sendTestEmail('jane.doe@domain.com', self::ADMIN_SERVER + [
            'HTTP_ACCEPT_LANGUAGE' => 'fr-FR,fr;q=0.9'
        ]));
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        self::assertCount(1, $emails);
        self::assertSame('jane.doe@domain.com', $emails[0]->getTo()[0]->getAddress());
        self::assertSame('[DEV] Test du serveur de messagerie', $emails[0]->getSubject());

        self::assertErrorBody(
            '{"code":502,"message":"The mail server did not accept the email. Check its host, its port, the '
            . 'encryption and the account credentials."}',
            $this->sendTestEmail('jane.doe@domain.com')
        );
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_GATEWAY);
    }
}
