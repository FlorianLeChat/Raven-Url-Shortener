<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use LogicException;
use Twig\Environment;
use Twig\Error\Error;
use Symfony\Component\Mime\Email;
use App\Infrastructure\Deployment;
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
 * Outside production, the subject starts with `[TEST]` or `[DEV]` and the layout opens with a banner naming the
 *  deployment, so a test email is never taken for a real one.
 */
final readonly class EmailRenderer
{
    /**
     * @param string $logoPath Raven mark attached to every email (`templates/emails/images/raven.png`).
     * @param string $siteUrl Address of the public website linked in the footer (`FRONTEND_URL`), empty for none.
     */
    public function __construct(
        private Environment $twig,
        private string $logoPath,
        private string $siteUrl,
        private Deployment $deployment
    ) {
    }

    /**
     * Prefixes the subject with the deployment when it is not the production: `[TEST]` for the test deployment,
     *  `[DEV]` for any other.
     */
    private function prefixSubject(string $subject): string
    {
        return match ($this->deployment->environment) {
            Deployment::PRODUCTION => $subject,
            'test' => '[TEST] ' . $subject,
            default => '[DEV] ' . $subject
        };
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
     * @param array<string, mixed> $context Variables of the templates, `locale` included; `subject`, `site_url`
     *  and `environment` (empty in production) are added. The templates receive the subject without the prefix
     *  of the deployment, which the banner already states.
     */
    public function create(Address $recipient, string $subject, string $template, array $context): Email
    {
        $context['subject'] = $subject;
        $context['site_url'] = $this->siteUrl;
        $context['environment'] = $this->deployment->isProduction() ? '' : $this->deployment->environment;

        return new Email()
            ->to($recipient)
            ->subject($this->prefixSubject($subject))
            ->html($this->render(sprintf('emails/%s.html.twig', $template), $context))
            ->text($this->render(sprintf('emails/%s.txt.twig', $template), $context))
            ->addPart(DataPart::fromPath($this->logoPath, 'raven.png', 'image/png')->asInline());
    }
}
