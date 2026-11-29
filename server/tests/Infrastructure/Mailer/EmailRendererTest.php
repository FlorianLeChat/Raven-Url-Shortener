<?php

namespace App\Tests\Infrastructure\Mailer;

use LogicException;
use Symfony\Component\Mime\Address;
use App\Infrastructure\Mailer\EmailRenderer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tests of EmailRenderer on a broken template; the senders cover the templates that render.
 */
final class EmailRendererTest extends KernelTestCase
{
    public function testCreateWithMissingVariable(): void
    {
        /** @var EmailRenderer $renderer */
        $renderer = self::getContainer()->get(EmailRenderer::class);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Unable to render the email "emails/report_outcome.html.twig".');

        $renderer->create(new Address('jane.doe@domain.com'), 'Subject', 'report_outcome', ['locale' => 'en']);
    }
}
