<?php

declare(strict_types=1);

namespace App\Tests\Action;

use App\Tests\TestHelperTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Compares the whole JSON body of each endpoint answering one with a recorded copy in `Snapshot/`, so a change
 *  in the way the bodies are built cannot alter them unnoticed. The values drawn for each request are replaced
 *  before the comparison: identifiers, dates and secrets.
 */
final class ResponseBodyTest extends WebTestCase
{
    use TestHelperTrait;

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    /**
     * A UUID, such as the identifier of an entity.
     */
    private const string UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    /**
     * The `date` of a date object, as `json_encode()` writes a DateTimeImmutable.
     */
    private const string DATE_PATTERN = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}$/';

    /**
     * A day of the statistics, which moves with the date of the run.
     */
    private const string DAY_PATTERN = '/^\d{4}-\d{2}-\d{2}$/';

    /**
     * Keys of the secrets drawn for each request: the API key of a link, the clear value of an access key
     *  and the secret of a webhook.
     */
    private const array SECRET_KEYS = ['apiKey', 'key', 'secret'];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Replaces the values drawn for each request by a placeholder naming their kind.
     */
    private static function normalize(mixed $value, string|int $key = ''): mixed
    {
        if (is_array($value)) {
            $normalized = [];

            foreach ($value as $itemKey => $item) {
                $normalized[$itemKey] = self::normalize($item, $itemKey);
            }

            return $normalized;
        }

        if (!is_string($value)) {
            return $value;
        }

        return match (true) {
            in_array($key, self::SECRET_KEYS, true) => '<secret>',
            preg_match(self::UUID_PATTERN, $value) === 1 => '<uuid>',
            preg_match(self::DATE_PATTERN, $value) === 1 => '<date>',
            preg_match(self::DAY_PATTERN, $value) === 1 => '<day>',
            default => $value
        };
    }

    /**
     * Sends the request, with its JSON body when it has one, then compares its status and its body with the recorded copy.
     *
     * @param array<string, mixed> $body
     * @return array<mixed> The decoded body, before its values are replaced.
     */
    private function assertBody(string $snapshot, int $status, string $method, string $uri, array $body = []): array
    {
        $content = $body !== [] ? (string) json_encode($body) : null;

        $this->client->request($method, $uri, server: self::ADMIN_HEADERS + self::JSON_HEADERS, content: $content);

        self::assertResponseStatusCodeSame($status);

        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $path = sprintf('%s/Snapshot/%s.json', __DIR__, $snapshot);

        self::assertIsArray($decoded);
        self::assertJsonStringEqualsJsonFile($path, (string) json_encode(self::normalize($decoded)));

        return $decoded;
    }

    public function testLinkBodies(): void
    {
        $this->assertBody('create-link', 201, 'POST', '/v1/link', [
            'url' => 'https://example.com',
            'slug' => 'snapshot',
            'options' => [
                'password' => 'password123',
                'expiresAt' => '+6 months',
                'maxVisits' => 10,
                'apiManagement' => true
            ]
        ]);

        $this->assertBody('get-link', 200, 'GET', '/v1/link/test1');
        $this->assertBody('patch-link', 200, 'PATCH', '/v1/link/snapshot', ['field' => 'maxVisits', 'value' => '5']);
        $this->assertBody('replace-link', 200, 'PUT', '/v1/link/snapshot', [
            'url' => 'https://example.org',
            'options' => ['maxVisits' => 20, 'maxVisitsAction' => 'delete']
        ]);
        $this->assertBody('test-webhook', 200, 'POST', '/v1/link/test1/webhook/test');
        $this->assertBody('test-mqtt', 200, 'POST', '/v1/link/test1/mqtt/test');
        $this->assertBody('check-slug', 200, 'POST', '/v1/slug', ['slug' => 'free-slug']);
    }

    public function testReportBodies(): void
    {
        $report = $this->assertBody('report-link', 201, 'POST', '/v1/link/test2/report', [
            'reason' => 'This link leads to a phishing page.',
            'email' => 'reporter@example.com'
        ]);

        $this->assertBody('review-report', 200, 'PATCH', '/v1/report/' . $report['id'], ['status' => 'accepted']);
    }

    public function testStatisticsBodies(): void
    {
        $this->assertBody('link-statistics', 200, 'GET', '/v1/link/test1/statistics?days=7');
        $this->assertBody('instance-statistics', 200, 'GET', '/v1/statistics?days=7');
    }

    /**
     * Lists the keys before creating one: the new key would share its creation second with the keys
     *  of the fixtures, and the list sorted by creation date would order them at random.
     */
    public function testAccessKeyBodies(): void
    {
        $this->assertBody('list-access-keys', 200, 'GET', '/v1/access-key');

        $accessKey = $this->assertBody('create-access-key', 201, 'POST', '/v1/access-key', [
            'name' => 'snapshot',
            'capabilities' => ['trusted_links'],
            'allowedOrigins' => ['https://example.com'],
            'expiresAt' => '+6 months'
        ]);

        $this->assertBody('revoke-access-key', 200, 'DELETE', '/v1/access-key/' . $accessKey['id']);
    }
}
