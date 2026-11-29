<?php

namespace App\Infrastructure\Mailer;

use LogicException;
use Twig\Environment;
use Twig\Error\Error;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Builds the emails of the API from a pair of templates in `templates/emails`: `<name>.html.twig`, which extends
 *  the receipt layout, and `<name>.txt.twig`, its plain-text part. Their texts are the keys of the `emails`
 *  translation domain (`locales/emails.*.php`), in the locale given to the templates.
 * Both parts are rendered here, not by the Mailer listener of TemplatedEmail: the message is complete before it
 *  reaches the transport, whichever transport it is.
 * The raven mark travels inside the message as the `raven.png` inline part: a remote image would be blocked by most
 *  clients and would tell the server who opened the email.
 */
final class EmailRenderer
{
    /**
     * @param string $logoPath Raven mark attached to every email (`templates/emails/images/raven.png`).
     * @param string $siteUrl Address of the public website linked in the footer (`FRONTEND_URL`), empty for none.
     */
    public function __construct(
        private readonly Environment $twig,
        private readonly string $logoPath,
        private readonly string $siteUrl
    ) {
    }

    /**
     * Renders one template. The templates ship with the code and receive no user input but their variables:
     *  a template that fails to render is a bug, not a condition the callers can handle.
     * @param array<string, mixed> $context
     * @throws LogicException When the template is missing, invalid or lacks a variable.
     */
    private function render(string $template, array $context): string
    {
        try {
            return $this->twig->render($template, $context);
        } catch (Error $error) {
            throw new LogicException(sprintf('Unable to render the email "%s".', $template), 0, $error);
        }
    }

    /**
     * @param string $template Name of the template pair, without folder nor extension.
     * @param array<string, mixed> $context Variables of the templates, `locale` included; `subject` and `site_url`
     *  are added.
     */
    public function create(Address $recipient, string $subject, string $template, array $context): Email
    {
        $context['subject'] = $subject;
        $context['site_url'] = $this->siteUrl;

        return (new Email())
            ->to($recipient)
            ->subject($subject)
            ->html($this->render(sprintf('emails/%s.html.twig', $template), $context))
            ->text($this->render(sprintf('emails/%s.txt.twig', $template), $context))
            ->addPart(DataPart::fromPath($this->logoPath, 'raven.png', 'image/png')->asInline());
    }
}
