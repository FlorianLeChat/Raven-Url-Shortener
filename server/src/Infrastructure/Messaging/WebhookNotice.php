<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

/**
 * Text of an event for the reader of a service such as Discord or Slack, written by WebhookNoticeWriter in their
 *  language, before WebhookPayloadFactory gives it the shape the service expects.
 *
 * @author Claude
 */
final readonly class WebhookNotice
{
    /**
     * @param string $title What happened, never holding a value of the link.
     * @param string $url Short link the title leads to, empty when the address of the website is unknown.
     * @param array<string, string> $fields Details by translated label. A value may come from anyone: a service
     *  must show it as plain text.
     * @param string $footer API that sent the event, with its version and its deployment.
     *
     * @author Claude
     */
    public function __construct(
        public string $title,
        public string $url,
        public array $fields,
        public string $footer
    ) {
    }

    /**
     * Writes the title, the fields and the footer one per line, for a service that reads plain text.
     *
     * @author Claude
     */
    public function toText(): string
    {
        $lines = [];

        foreach ($this->fields as $label => $value) {
            $lines[] = $label . ': ' . $value;
        }

        return implode("\n", [...$lines, $this->footer]);
    }
}
