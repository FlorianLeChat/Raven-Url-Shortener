<?php

declare(strict_types=1);

namespace App\Tests\Infrastructure\Logging;

use stdClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;
use App\Domain\Instance\Enum\LogMasking;
use App\Infrastructure\Logging\LogSanitizer;
use App\Infrastructure\Logging\PersonalDataMasker;

/**
 * Tests of LogSanitizer and PersonalDataMasker.
 */
final class LogSanitizerTest extends TestCase
{
    public function testValue(): void
    {
        $uuid = Uuid::v7();

        $sanitized = LogSanitizer::value([
            'password' => 'hunter2',
            'X-RVN-Api-Key' => ['secret-key'],
            'key' => 'abc',
            'keyboard' => 'kept',
            'passwordProtected' => true,
            'emptyToken' => '',
            'reporterEmail' => 'johndoe.reporter@domain.com',
            'nested' => ['webhookSecret' => 'whsec', 'count' => 3, 'enabled' => true, 'missing' => null],
            'id' => $uuid,
            'object' => new stdClass()
        ]);

        self::assertSame([
            'password' => '***',
            'X-RVN-Api-Key' => '***',
            'key' => '***',
            'keyboard' => 'kept',
            'passwordProtected' => true,
            'emptyToken' => '',
            'reporterEmail' => 'john******rter@domain.com',
            'nested' => ['webhookSecret' => '***', 'count' => 3, 'enabled' => true, 'missing' => null],
            'id' => $uuid->toRfc4122(),
            'object' => 'stdClass'
        ], $sanitized);
    }

    public function testText(): void
    {
        $uuid = Uuid::v7();
        $text = "Reported by jane@domain.com\n  on https://example.com/hook?token=abc#top";

        self::assertSame(
            'Reported by j***@domain.com on https://example.com/***',
            LogSanitizer::text($text)
        );
        self::assertSame(
            'Max duration was reached for "https://hooks.slack.com/***", broker mqtts://broker.example.com:8883',
            LogSanitizer::text(
                'Max duration was reached for "https://hooks.slack.com/services/T0/B0/secret", '
                . 'broker mqtts://user:pass@broker.example.com:8883'
            )
        );
        self::assertSame($uuid->toRfc4122(), LogSanitizer::text($uuid->toBinary()));
        self::assertSame('0xff00', LogSanitizer::text("\xff\x00"));
        self::assertSame(str_repeat('a', 4000) . '...[truncated]', LogSanitizer::text(str_repeat('a', 4001)));
    }

    public function testBody(): void
    {
        self::assertSame(
            '{"url":"https://example.com/***","options":{"password":"***"}}',
            LogSanitizer::body('{"url": "https://example.com/?a=1", "options": {"password": "secret"}}')
        );
        self::assertSame(
            '{"field":"password","value":"***"}',
            LogSanitizer::body('{"field": "password", "value": "MySecretPass99"}')
        );
        self::assertSame(
            '{"field":"slug","value":"my-link"}',
            LogSanitizer::body('{"field": "slug", "value": "my-link"}')
        );
        self::assertSame(
            '{"text":"{\\"apiKey\\":\\"***\\",\\"slug\\":\\"my-link\\"}","note":"{broken"}',
            LogSanitizer::body('{"text": "{\\"apiKey\\": \\"secret\\", \\"slug\\": \\"my-link\\"}", "note": "{broken"}')
        );
        self::assertSame('', LogSanitizer::body(''));
        self::assertSame('[unreadable body, 27 bytes]', LogSanitizer::body('{"password":"MySecretPass99'));
        self::assertSame('[unreadable body, 23 bytes]', LogSanitizer::body('password=MySecretPass99'));
        self::assertSame('[unreadable body, 2 bytes]', LogSanitizer::body('42'));
        self::assertSame('***', PersonalDataMasker::maskEmail('not an address'));
    }

    /**
     * Less masking shows the personal data, never a secret, a webhook address nor the parameters of a statement.
     */
    public function testLessMasking(): void
    {
        $values = [
            'email' => 'jane@domain.com',
            'password' => 'hunter2',
            'url' => 'https://user:pass@example.com/page?id=4&token=abc#key',
            'page' => 'https://example.com',
            'message' => 'Failed for jane@domain.com on https://hooks.example.com/T0/secret',
            'options' => ['webhookUrl' => 'https://hooks.example.com/T0/secret'],
            'operatorWebhook' => ['url' => 'https://hooks.example.com/T0/secret'],
            'params' => ['url' => 'https://hooks.example.com/T0/secret', 'json' => '["https://example.com/T0/secret"]']
        ];
        $shown = [
            'email' => 'jane@domain.com',
            'password' => '***',
            'url' => 'https://example.com/***',
            'page' => 'https://example.com',
            'message' => 'Failed for jane@domain.com on https://hooks.example.com/***',
            'options' => ['webhookUrl' => 'https://hooks.example.com/***'],
            'operatorWebhook' => ['url' => 'https://hooks.example.com/***'],
            'params' => ['url' => 'https://hooks.example.com/***', 'json' => '["https://example.com/***"]']
        ];

        self::assertSame($shown, LogSanitizer::value($values, masking: LogMasking::Partial));
        self::assertSame(
            [...$shown, 'url' => 'https://example.com/page?id=4&token=***#***'],
            LogSanitizer::value($values, masking: LogMasking::None)
        );
        self::assertSame(
            '{"url":"https://example.com/page","email":"jane@domain.com"}',
            LogSanitizer::body('{"url": "https://example.com/page", "email": "jane@domain.com"}', LogMasking::None)
        );
    }
}
