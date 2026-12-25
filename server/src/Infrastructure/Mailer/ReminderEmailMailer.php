<?php

declare(strict_types=1);

namespace App\Infrastructure\Mailer;

use Psr\Log\LoggerInterface;
use App\Domain\Shared\SecretKey;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use App\Domain\Link\Entity\LinkApiKey;
use Psr\Cache\InvalidArgumentException;
use App\Domain\Link\Port\ReminderMailer;
use Symfony\Component\Mailer\MailerInterface;
use App\Infrastructure\Messaging\SendApiKeyReminder;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Messaging\SendReminderConfirmation;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use App\Infrastructure\Persistence\Repository\LinkApiKeyRepository;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Emails the owner of a link who left a reminder address: first the confirmation of the address, which links to the
 *  `/reminder` page of the website with the token in the fragment of the URL, never sent to a server, then the
 *  reminders a week and a day before the API key expires (see ApiKeyExpirationNotice), which link to the management
 *  page. The emails are the `reminder_confirmation` and `api_key_reminder` template pairs (see EmailRenderer), in the
 *  language of the request that set the address.
 * They name the link by its slug only: never the API key nor the target URL, and nothing tracks the reader.
 * Like ReportReviewMailer, the emails are queued during the request or the command and handed to Messenger once
 *  it ends (see `config/services.php`); the `worker` service sends them, the address read again from the database.
 * The confirmation of an address waits ReminderConfirmationBatch::BATCH_SECONDS in the queue, while the batch
 *  remembers its token for that address: the keys set to the same address meanwhile take that token, and the one
 *  email sent lists all their slugs, so whoever set an address sees every link it was given for.
 *
 * @author Claude
 */
final class ReminderEmailMailer implements ReminderMailer
{
    /**
     * @var array<int, SendReminderConfirmation|SendApiKeyReminder> Emails waiting for the end of the request.
     */
    private array $queuedEmails = [];

    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly MailerInterface $mailer,
        private readonly EmailRenderer $renderer,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $bus,
        private readonly LinkApiKeyRepository $repository,
        private readonly ReminderConfirmationBatch $batch,
        private readonly InstanceSettingsRepository $settings
    ) {
    }

    /**
     * Address of a page of the website, without the trailing slash of its address (see WebsiteSettings::$frontendUrl).
     *
     * @author Claude
     */
    private function getPageUrl(string $path): string
    {
        return rtrim($this->renderer->getSiteUrl(), '/') . $path;
    }


    /**
     * Builds an email of the template pair to the address of the key, its subject read from `<prefix>.subject`.
     *
     * The subject names a single link, and counts several: a management key may hold a hundred.
     *
     * @param string[] $slugs Slugs of the links the email is about.
     * @param array<string, int|string> $context Variables of the templates, besides `slug` (the slugs joined by
     *  commas), `link_field` (the translation key naming them, singular or plural) and `locale`.
     *
     * @author Claude
     */
    private function createEmail(
        LinkApiKey $apiKey,
        string $address,
        array $slugs,
        string $template,
        array $context
    ): Email {
        $locale = $apiKey->reminderLocale ?? 'en';
        $slug = implode(', ', $slugs);
        $count = count($slugs);
        $parameters = ['%slug%' => $slug, '%count%' => $count];
        $subject = $this->translator->trans($template . '.subject', $parameters, 'emails', $locale);
        $linkField = $template . ($count > 1 ? '.field.links' : '.field.link');

        return $this->renderer->create(
            new Address($address),
            $subject,
            $template,
            ['slug' => $slug, 'link_field' => $linkField, 'locale' => $locale] + $context
        );
    }

    /**
     * The website confirms the address: without it, or without SMTP, no address is accepted.
     *
     * @author Claude
     */
    public function isAvailable(): bool
    {
        return $this->renderer->canSend() && $this->renderer->getSiteUrl() !== '';
    }

    /**
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    public function findQueuedToken(string $email): ?string
    {
        return $this->batch->find($email);
    }

    /**
     * Reads the confirmation of the day of the mailbox, without counting one.
     *
     * @author Claude
     */
    public function canConfirm(string $email): bool
    {
        return $this->batch->canOpen($email);
    }

    /**
     * Opens the batch of the address for the delay of the email, and counts its confirmation of the day.
     * @throws InvalidArgumentException
     *
     * @author Claude
     */
    public function queueConfirmation(LinkApiKey $apiKey, string $token): void
    {
        $this->batch->open((string) $apiKey->reminderEmail, SecretKey::hash($token));
        $this->queuedEmails[] = new SendReminderConfirmation($apiKey->id, $token);
    }

    /**
     * Queues the reminder of the coming expiration of the key, when its address is confirmed.
     *
     * @author Claude
     */
    public function queueReminder(LinkApiKey $apiKey): void
    {
        if ($apiKey->hasConfirmedReminder()) {
            $this->queuedEmails[] = new SendApiKeyReminder($apiKey->id, $apiKey->expiresAt);
        }
    }

    /**
     * Hands the queued emails to Messenger when SMTP is enabled, a confirmation delayed by
     *  ReminderConfirmationBatch::BATCH_SECONDS, and empties the queue, which a FrankenPHP worker keeps between
     *  requests.
     * @throws ExceptionInterface When the queue cannot be reached.
     *
     * @author Claude
     */
    public function dispatchQueuedEmails(): void
    {
        $emails = $this->queuedEmails;
        $this->queuedEmails = [];

        foreach ($emails as $email) {
            if (!$this->renderer->canSend()) {
                $this->logger->warning('SMTP is disabled: the reminder email of API key {id} is not sent.', [
                    'id' => $email->apiKeyId->toRfc4122()
                ]);

                continue;
            }

            $stamps = $email instanceof SendReminderConfirmation ? [ReminderConfirmationBatch::createDelay()] : [];

            $this->bus->dispatch($email, $stamps);
        }
    }

    /**
     * Sends the confirmation to the keys still waiting for this token, listing their slugs, unless every address
     *  changed or was confirmed meanwhile. A transport failure leaves the handler, so Messenger tries the email again.
     * @throws TransportExceptionInterface When the SMTP server refuses or cannot be reached.
     *
     * @author Claude
     */
    #[AsMessageHandler]
    public function sendConfirmation(SendReminderConfirmation $confirmation): void
    {
        $apiKeys = $this->repository->findApiKeysByReminderToken(SecretKey::hash($confirmation->token));
        $apiKey = $apiKeys[0] ?? null;
        $address = $apiKey?->reminderEmail;

        if ($apiKey === null || $address === null) {
            return;
        }

        $slugs = array_merge(...array_map(static fn (LinkApiKey $key): array => $key->getSlugs(), $apiKeys));

        $this->mailer->send($this->createEmail($apiKey, $address, $slugs, 'reminder_confirmation', [
            'confirm_url' => $this->getPageUrl('/reminder#' . $confirmation->token),
            'days' => (string) LinkApiKey::REMINDER_CONFIRMATION_DAYS
        ]));
    }

    /**
     * Sends the reminder, one email for all the links of the key, unless the address was removed or the key rotated
     *  meanwhile.
     * @throws TransportExceptionInterface When the SMTP server refuses or cannot be reached.
     *
     * @author Claude
     */
    #[AsMessageHandler]
    public function sendReminder(SendApiKeyReminder $reminder): void
    {
        $apiKey = $this->repository->find($reminder->apiKeyId);
        $address = $apiKey?->reminderEmail;
        $link = $apiKey?->getOldestLink();
        $isSameExpiration = $apiKey?->expiresAt->getTimestamp() === $reminder->expiresAt->getTimestamp();

        if ($link === null || $address === null || !$apiKey->hasConfirmedReminder() || !$isSameExpiration) {
            return;
        }

        $locale = $apiKey->reminderLocale ?? 'en';
        $gracePeriod = $this->settings->get()->links->managementKeys->getGracePeriod();

        $this->mailer->send($this->createEmail($apiKey, $address, $apiKey->getSlugs(), 'api_key_reminder', [
            'expires_on' => EmailRenderer::formatDate($apiKey->expiresAt, $locale),
            'rotation_deadline' => EmailRenderer::formatDate($apiKey->getRotationDeadline($gracePeriod), $locale),
            'manage_url' => $this->getPageUrl('/manage?link=' . rawurlencode($link->slug))
        ]));
    }
}
