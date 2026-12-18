<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Mailer;

use LogicException;
use Twig\Environment;
use App\Tests\TestHelperTrait;
use App\Infrastructure\Deployment;
use Symfony\Component\Mime\Address;
use App\Infrastructure\Mailer\EmailRenderer;
use App\Tests\Mock\InMemoryInstanceSettingsRepository;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of EmailRenderer on a broken template and on each deployment; the senders cover the templates, rendered
 *  under the `phpunit` environment.
 */
final class EmailRendererTest extends KernelTestCase
{
    use TestHelperTrait;

    /**
     * Creates the renderer of the given deployment, with the templates of the container.
     */
    private function createRenderer(string $environment): EmailRenderer
    {
        /** @var Environment $twig */
        $twig = self::getContainer()->get(Environment::class);
        $logoPath = self::getContainer()->getParameter('kernel.project_dir') . '/templates/emails/images/raven.png';

        $settings = new InMemoryInstanceSettingsRepository();
        $settings->settings->smtp->username = 'raven@domain.com';

        return new EmailRenderer($twig, $logoPath, new Deployment($environment, '1.4.0'), $settings);
    }

    public function testCreateWithMissingVariable(): void
    {
        self::changeSmtp(true);

        /** @var EmailRenderer $renderer */
        $renderer = self::getContainer()->get(EmailRenderer::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to render the email "emails/report_outcome.html.twig".');

        $renderer->create(new Address('jane.doe@domain.com'), 'Subject', 'report_outcome', ['locale' => 'en']);
    }

    public function testCreateByDeployment(): void
    {
        $recipient = new Address('admin@domain.com');
        $context = ['locale' => 'en', 'count' => 1];

        $production = $this->createRenderer('production')->create($recipient, 'Summary', 'reports_summary', $context);
        $development = $this->createRenderer('development')->create($recipient, 'Summary', 'reports_summary', $context);
        $test = $this->createRenderer('test')->create($recipient, 'Summary', 'reports_summary', $context);

        self::assertSame('Summary', $production->getSubject());
        self::assertSame('[TEST] Summary', $test->getSubject());
        self::assertStringNotContainsString('environment', (string) $production->getHtmlBody());
        self::assertStringNotContainsString('environment', (string) $production->getTextBody());
        self::assertSame('[DEV] Summary', $development->getSubject());
        self::assertStringContainsString(
            'This email comes from the development environment.',
            (string) $development->getHtmlBody()
        );
    }
}
