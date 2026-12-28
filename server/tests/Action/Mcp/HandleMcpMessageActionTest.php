<?php

declare(strict_types=1);

namespace App\Tests\Action\Mcp;

use stdClass;
use ReflectionClass;
use App\Tests\TestHelperTrait;
use Symfony\Component\Uid\Uuid;
use App\Infrastructure\Mcp\McpError;
use App\Infrastructure\Mcp\McpMessage;
use App\Infrastructure\Mcp\McpLinkBatch;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use App\Domain\Instance\Entity\McpSettings;
use App\Domain\Instance\Enum\AssistantTool;
use App\Infrastructure\Http\OriginListener;
use App\Infrastructure\Mcp\McpOutputSchema;
use App\Infrastructure\Mcp\McpToolCatalogue;
use App\Infrastructure\Mcp\McpRequestFactory;
use App\Tests\Mock\HttpClientResponseFactory;
use Symfony\Component\HttpFoundation\Request;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Domain\Instance\Entity\InstanceSettings;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;
use App\Infrastructure\Persistence\Fixture\AccessKeyFixture;

/**
 * Tests of `POST /v1/mcp`.
 *
 * @author Claude
 */
final class HandleMcpMessageActionTest extends WebTestCase
{
    use TestHelperTrait;

    private const string OWNER_KEY = '7hLtoMvpr3NDyd+l3FFeaZD68HGTffHniUUQPjwGy28=';
    private const array OWNER_HEADERS = ['HTTP_Authorization' => 'Bearer ' . self::OWNER_KEY];

    private const array ADMIN_HEADERS = ['HTTP_Authorization' => 'Bearer ' . AccessKeyFixture::ADMIN_KEY];

    /**
     * Access key granting `captcha_bypass` among others.
     *
     * @author Claude
     */
    private const array ACCESS_KEY_HEADERS = ['HTTP_X_RVN_API_KEY' => 'ysvT1q67SCh7h+jAqC/gbrISbIMsuCBONZL4sK8/Urs='];

    private const array MODERN_META = [
        'io.modelcontextprotocol/protocolVersion' => McpMessage::MODERN_VERSION,
        'io.modelcontextprotocol/clientCapabilities' => []
    ];

    private KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = self::createClient();

        self::loadFixtures($this->client->getKernel()->getProjectDir());
    }

    /**
     * Sends a body and decodes the answer.
     *
     * @param array<string, string> $headers
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function send(string $body, array $headers = []): array
    {
        $this->client->request('POST', '/v1/mcp', server: $headers + self::JSON_HEADERS, content: $body);

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    /**
     * Sends a request of an earlier version, which carries no metadata.
     *
     * @param array<string, mixed> $params
     * @param array<string, string> $headers
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function request(string $method, array $params = [], array $headers = []): array
    {
        $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params];

        return $this->send((string) json_encode($body), $headers);
    }

    /**
     * Calls a tool and answers its result.
     *
     * @param array<string, mixed> $arguments
     * @param array<string, string> $headers
     * @return array<string, mixed>
     *
     * @author Claude
     */
    private function call(string $tool, array $arguments, array $headers = []): array
    {
        $body = $this->request('tools/call', ['name' => $tool, 'arguments' => (object) $arguments], $headers);

        self::assertResponseIsSuccessful();

        $result = $body['result'];
        $schema = McpOutputSchema::find(AssistantTool::from($tool));

        if (!$result['isError']) {
            self::assertSame($schema !== null, isset($result['structuredContent']), $tool);
        }

        if ($schema !== null && isset($result['structuredContent'])) {
            self::assertMatchesSchema($schema, $result['structuredContent'], $tool);
        }

        return $result;
    }

    /**
     * Checks a value against the part of JSON Schema that McpOutputSchema uses: the types, the fields and the items.
     *
     * @param array<string, mixed> $schema
     *
     * @author Claude
     */
    private static function assertMatchesSchema(array $schema, mixed $value, string $path): void
    {
        $types = [
            'string' => is_string($value),
            'integer' => is_int($value),
            'boolean' => is_bool($value),
            'null' => $value === null,
            'array' => is_array($value) && array_is_list($value),
            'object' => is_array($value) && ($value === [] || !array_is_list($value))
        ];

        self::assertContains(true, array_intersect_key($types, array_flip((array) $schema['type'])), $path);

        if (!is_array($value)) {
            return;
        }

        foreach ($schema['required'] ?? [] as $name) {
            self::assertArrayHasKey($name, $value, $path);
        }

        foreach (array_intersect_key($schema['properties'] ?? [], $value) as $name => $property) {
            self::assertMatchesSchema($property, $value[$name], $path . '.' . $name);
        }

        foreach (isset($schema['items']) ? $value : [] as $index => $item) {
            self::assertMatchesSchema($schema['items'], $item, $path . '.' . $index);
        }
    }

    /**
     * Opens every tool, those of the administrator included.
     *
     * @author Claude
     */
    private function openEveryTool(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->mcp->tools = AssistantTool::values();
        });
    }

    public function testInitialize(): void
    {
        $result = $this->request('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => []])['result'];

        self::assertSame('2025-06-18', $result['protocolVersion']);
        self::assertSame('raven-url-shortener', $result['serverInfo']['name']);
        self::assertStringContainsString(
            '"capabilities":{"tools":{},"prompts":{}}',
            (string) $this->client->getResponse()->getContent()
        );
        self::assertSame(
            '2025-11-25',
            $this->request('initialize', ['protocolVersion' => '2024-11-05'])['result']['protocolVersion']
        );

        $this->send('{"jsonrpc":"2.0","method":"notifications/initialized"}');

        self::assertResponseStatusCodeSame(Response::HTTP_ACCEPTED);
        self::assertSame('', $this->client->getResponse()->getContent());

        $this->request('ping');

        self::assertSame('{"jsonrpc":"2.0","id":1,"result":{}}', $this->client->getResponse()->getContent());

        self::assertSame(McpError::METHOD_NOT_FOUND, $this->request('resources/list')['error']['code']);
        self::assertResponseIsSuccessful();
    }

    public function testModernRequests(): void
    {
        $headers = ['HTTP_MCP_PROTOCOL_VERSION' => McpMessage::MODERN_VERSION];
        $meta = ['_meta' => self::MODERN_META];

        $result = $this->request(
            'server/discover',
            $meta,
            $headers + ['HTTP_MCP_METHOD' => 'server/discover']
        )['result'];

        self::assertSame('complete', $result['resultType']);
        self::assertSame(['2026-07-28', '2025-11-25', '2025-06-18'], $result['supportedVersions']);
        self::assertSame('public', $result['cacheScope']);

        $result = $this->request('tools/list', $meta, $headers + ['HTTP_MCP_METHOD' => 'tools/list'])['result'];

        self::assertSame([
            'create_link',
            'check_slug',
            'report_link',
            'get_link',
            'list_links',
            'get_link_statistics',
            'update_link',
            'set_link_state',
            'rotate_key',
            'delete_link',
            'create_links',
            'inspect_link',
            'get_qr_code',
            'get_management_key',
            'compare_statistics',
            'attach_link',
            'detach_link',
            'regenerate_slug',
            'regenerate_id',
            'request_trust',
            'test_webhook',
            'test_mqtt'
        ], array_column($result['tools'], 'name'));
        self::assertSame('private', $result['cacheScope']);

        $result = $this->request(
            'tools/call',
            $meta + ['name' => 'check_slug', 'arguments' => ['slug' => 'free-slug']],
            $headers + ['HTTP_MCP_METHOD' => 'tools/call', 'HTTP_MCP_NAME' => '=?base64?Y2hlY2tfc2x1Zw==?=']
        )['result'];

        self::assertSame(['available' => true], $result['structuredContent']);
        self::assertSame('complete', $result['resultType']);
        self::assertArrayNotHasKey('ttlMs', $result);

        $result = $this->request('prompts/list', $meta, $headers + ['HTTP_MCP_METHOD' => 'prompts/list'])['result'];
        self::assertSame('private', $result['cacheScope']);

        $prompt = $meta + ['name' => 'review_my_links'];
        $promptHeaders = $headers + ['HTTP_MCP_METHOD' => 'prompts/get'];
        self::assertSame(McpError::HEADER_MISMATCH, $this->request('prompts/get', $prompt, $promptHeaders)['error']['code']);

        $result = $this->request(
            'prompts/get',
            $prompt,
            $promptHeaders + ['HTTP_MCP_NAME' => 'review_my_links']
        )['result'];
        self::assertSame('complete', $result['resultType']);
        self::assertArrayNotHasKey('ttlMs', $result);

        $body = $this->request('ping', $meta, $headers + ['HTTP_MCP_METHOD' => 'ping']);

        self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        self::assertSame(McpError::METHOD_NOT_FOUND, $body['error']['code']);
    }

    /**
     * @param array<string, string> $headers
     */
    #[DataProvider('provideRefusedMessages')]
    public function testRefusedMessage(string $body, array $headers, int $code): void
    {
        $answer = $this->send($body, $headers);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        self::assertSame($code, $answer['error']['code']);
    }

    /**
     * @return iterable<string, array{string, array<string, string>, int}>
     */
    public static function provideRefusedMessages(): iterable
    {
        $meta = (string) json_encode(['io.modelcontextprotocol/clientCapabilities' => (object) []] + self::MODERN_META);
        $modern = ['HTTP_MCP_PROTOCOL_VERSION' => McpMessage::MODERN_VERSION];
        $list = '{"jsonrpc":"2.0","id":"a","method":"tools/list","params":{"_meta":%s}}';

        yield 'malformed JSON' => ['{', [], McpError::PARSE_ERROR];
        yield 'not an object' => ['42', [], McpError::INVALID_REQUEST];
        yield 'batch' => ['[{"jsonrpc":"2.0","id":1,"method":"ping"}]', [], McpError::INVALID_REQUEST];
        yield 'null identifier' => ['{"jsonrpc":"2.0","id":null,"method":"ping"}', [], McpError::INVALID_REQUEST];
        yield 'response' => ['{"jsonrpc":"2.0","id":1,"result":{}}', [], McpError::INVALID_REQUEST];
        yield 'unknown version' => [
            sprintf($list, '{}'),
            ['HTTP_MCP_PROTOCOL_VERSION' => '1900-01-01'],
            McpError::UNSUPPORTED_VERSION
        ];
        yield 'missing metadata' => [sprintf($list, 'null'), $modern, McpError::INVALID_PARAMS];
        yield 'missing method header' => [sprintf($list, $meta), $modern, McpError::HEADER_MISMATCH];
        yield 'missing version header' => [
            sprintf($list, $meta),
            ['HTTP_MCP_METHOD' => 'tools/list'],
            McpError::HEADER_MISMATCH
        ];
    }

    public function testRefusedRequests(): void
    {
        $this->client->request('POST', '/v1/mcp', server: ['CONTENT_TYPE' => 'text/plain'], content: '{}');
        self::assertResponseStatusCodeSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE);

        $this->client->request('GET', '/v1/mcp');
        self::assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);

        $body = $this->request('tools/call', ['name' => 'drop_database']);
        self::assertSame('Unknown tool.', $body['error']['message']);

        $body = $this->request('tools/call', ['name' => 'review_report'], self::ADMIN_HEADERS);
        self::assertSame(McpError::INVALID_PARAMS, $body['error']['code']);
        self::assertSame('The administrator has closed this tool.', $body['error']['message']);

        $body = $this->request('tools/call', ['arguments' => 'none', 'name' => 'check_slug']);
        self::assertSame('The arguments must be an object.', $body['error']['message']);
    }

    public function testInvalidArguments(): void
    {
        $problems = [
            'The argument "url" is required.' => [],
            'The argument "captcha" does not exist.' => ['url' => 'https://www.google.com/', 'captcha' => 'x'],
            'The argument "url" must be of type string.' => ['url' => ['https://www.google.com/']],
            'The argument "maxVisits" must be of type integer or null.' => [
                'url' => 'https://www.google.com/',
                'maxVisits' => true
            ],
            'The argument "slug" must be of type string.' => ['url' => 'https://www.google.com/', 'slug' => 1.5]
        ];

        foreach ($problems as $text => $arguments) {
            $result = $this->call('create_link', $arguments);

            self::assertTrue($result['isError']);
            self::assertSame($text, $result['content'][0]['text']);
        }
    }

    /**
     * An assistant creates a link, then manages it with the key it received, given as an argument.
     */
    public function testLinkLifecycle(): void
    {
        $result = $this->call('create_link', [
            'url' => 'https://www.google.com/',
            'slug' => 'from-assistant',
            'apiManagement' => true,
            'maxVisits' => 5
        ]);
        $link = $result['structuredContent'];

        self::assertFalse($result['isError']);
        self::assertStringEndsWith('/redirect/from-assistant', $link['shortUrl']);
        self::assertSame(5, $link['options']['maxVisits']);
        self::assertSame($link, json_decode($result['content'][0]['text'], true));

        $access = ['identifier' => 'from-assistant', 'apiKey' => $link['options']['apiKey']];

        $link = $this->call('update_link', $access + [
            'url' => 'https://www.example.com/',
            'maxVisits' => null
        ])['structuredContent'];

        self::assertSame('https://www.example.com/', $link['url']);
        self::assertSame('from-assistant', $link['slug']);
        self::assertNull($link['options']['maxVisits']);

        $link = $this->call('set_link_state', $access + ['enabled' => false])['structuredContent'];
        self::assertFalse($link['enabled']);

        $link = $this->call('set_link_state', $access + ['enabled' => true])['structuredContent'];
        self::assertTrue($link['enabled']);

        $key = $this->call('rotate_key', $access)['structuredContent']['options']['apiKey'];
        self::assertNotSame($access['apiKey'], $key);
        self::assertTrue($this->call('get_link', $access)['isError']);

        $access['apiKey'] = $key;
        $result = $this->call('delete_link', $access);
        self::assertSame('Done.', $result['content'][0]['text']);

        $result = $this->call('get_link', $access);
        self::assertTrue($result['isError']);
        self::assertStringContainsString('"code":404', $result['content'][0]['text']);
    }

    /**
     * The key of the connection opens its own links only, and the visits stay uncounted.
     */
    public function testManagementKeyOfTheConnection(): void
    {
        $result = $this->call('get_link', ['identifier' => 'test1']);
        self::assertTrue($result['isError']);
        self::assertStringContainsString('"code":401', $result['content'][0]['text']);

        $result = $this->call('get_link', ['identifier' => 'test2'], self::OWNER_HEADERS);
        self::assertStringContainsString('"code":403', $result['content'][0]['text']);

        $visits = $this->call('get_link', ['identifier' => 'test1'], self::OWNER_HEADERS);
        $links = $this->call('list_links', ['identifier' => 'test1', 'page' => 1], self::OWNER_HEADERS);

        self::assertSame(
            $visits['structuredContent']['options']['visits'],
            $links['structuredContent']['items'][0]['options']['visits']
        );
        self::assertStringEndsWith('/redirect/test1', $links['structuredContent']['items'][0]['shortUrl']);

        $result = $this->call('get_link_statistics', ['identifier' => 'test1', 'days' => 7], self::OWNER_HEADERS);
        self::assertSame(7, $result['structuredContent']['period']['days']);

        $result = $this->call('get_link', ['identifier' => 'test2'], self::ADMIN_HEADERS);
        self::assertFalse($result['isError']);
    }

    /**
     * An assistant solves no CAPTCHA: without the access key that skips it, the API refuses the link in the language
     *  of the client.
     */
    public function testCaptcha(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->captcha->enabled = true;
            $settings->captcha->hmacKey = 'captcha-key';
            $settings->website->frontendUrl = '';
        });

        $arguments = ['url' => 'https://www.google.com/'];
        $result = $this->call('create_link', $arguments, ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertTrue($result['isError']);
        self::assertStringContainsString('CAPTCHA_MISSING_ERROR', $result['content'][0]['text']);
        self::assertMatchesRegularExpression('/"requestId":"[0-9a-f]{24}"/', $result['content'][0]['text']);
        self::assertStringContainsString('Cette requ', $result['content'][0]['text']);

        $result = $this->call('create_link', $arguments, self::ACCESS_KEY_HEADERS);

        self::assertFalse($result['isError']);
        self::assertArrayNotHasKey('shortUrl', $result['structuredContent']);
    }

    /**
     * With the consent of the administrator, an assistant creates a few links without the CAPTCHA, and still reports
     *  none without it.
     */
    public function testCreationWithoutCaptcha(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->captcha->enabled = true;
            $settings->captcha->hmacKey = 'captcha-key';
            $settings->website->mcp->captchaFree = true;
            $settings->website->mcp->dailyLinks = 1;
        });

        $arguments = ['url' => 'https://www.google.com/'];

        self::assertFalse($this->call('create_link', $arguments)['isError']);
        self::assertStringContainsString(
            '"code":429',
            $this->call('create_link', $arguments)['content'][0]['text']
        );
        self::assertFalse($this->call('create_link', $arguments, self::ACCESS_KEY_HEADERS)['isError']);
        self::assertStringContainsString(
            'CAPTCHA_MISSING_ERROR',
            $this->call('report_link', ['identifier' => 'test1', 'reason' => 'Phishing'])['content'][0]['text']
        );

        $this->client->jsonRequest('POST', '/v1/link', $arguments);
        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * The links of a call share the key issued with the first one created, which alone takes the webhook. A refused
     *  address does not stop the others, and nothing of it is saved.
     */
    public function testCreateSeveralLinks(): void
    {
        $result = $this->call('create_links', [
            'links' => [
                ['url' => 'https://' . HttpClientResponseFactory::UNREACHABLE_HOST . '/'],
                ['url' => 'https://www.google.com/', 'slug' => 'batch-one'],
                ['url' => 'https://www.example.com/', 'slug' => 'batch-one'],
                ['url' => 'https://www.example.org/', 'slug' => 'batch-two']
            ],
            'apiManagement' => true,
            'maxVisits' => 5,
            'webhookUrl' => 'https://webhook.example.com/batch',
            'webhookEvents' => ['link.visited']
        ]);
        $body = $result['structuredContent'];

        self::assertFalse($result['isError']);
        self::assertSame([2, 2], [$body['created'], $body['failed']]);
        self::assertSame(400, $body['items'][0]['error']['code']);
        self::assertStringContainsString('batch-one', (string) json_encode($body['items'][2]['error']));

        $first = $body['items'][1]['link'];
        $second = $body['items'][3]['link'];

        self::assertStringEndsWith('/redirect/batch-one', $first['shortUrl']);
        self::assertSame([5, 5], [$first['options']['maxVisits'], $second['options']['maxVisits']]);
        self::assertNull($second['options']['apiKey']);
        self::assertNotNull($first['options']['webhook']['secret']);
        self::assertNull($second['options']['webhook']['secret']);
        self::assertCount(1, self::getWebhookRequests('https://webhook.example.com/batch'));

        $key = ['apiKey' => $first['options']['apiKey']];
        $links = $this->call('list_links', $key)['structuredContent'];
        self::assertSame(['batch-two', 'batch-one'], array_column($links['items'], 'slug'));
        self::assertSame(2, $this->call('get_management_key', $key)['structuredContent']['links']);

        $ranking = $this->call('compare_statistics', $key + ['days' => 7])['structuredContent'];
        self::assertSame([], $ranking['items']);
    }

    /**
     * Creates two links with a batch of its own, whose requests the kernel given handles.
     *
     * @return stdClass&object{items: list<stdClass>, created: int, failed: int}
     *
     * @author Claude
     */
    private function runBatch(HttpKernelInterface $kernel, int $timeBudget): stdClass
    {
        $container = self::getContainer();
        $batch = new McpLinkBatch(
            $kernel,
            $container->get(McpRequestFactory::class),
            $container->get(ManagerRegistry::class),
            $container->get(EntityManagerInterface::class),
            $container->get(InstanceSettingsRepository::class),
            $timeBudget
        );
        $tool = McpToolCatalogue::all()[array_search(
            AssistantTool::CreateLinks,
            array_column(McpToolCatalogue::all(), 'name'),
            true
        )];

        return $batch->create(Request::create('/v1/mcp', 'POST', server: self::JSON_HEADERS), $tool, [
            'links' => [['url' => 'https://www.google.com/'], ['url' => 'https://www.example.com/']],
            'apiManagement' => true
        ]);
    }

    /**
     * The database refuses the first link, which closes the entity manager: the second one is still created.
     */
    public function testCreateLinkAfterDatabaseRefusal(): void
    {
        $kernel = self::getContainer()->get(HttpKernelInterface::class);
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        $closingKernel = $this->createStub(HttpKernelInterface::class);
        $calls = 0;
        $closingKernel->method('handle')->willReturnCallback(
            static function (Request $request, int $type) use ($kernel, $entityManager, &$calls): Response {
                if (++$calls > 1) {
                    return $kernel->handle($request, $type);
                }

                $entityManager->close();

                return new JsonResponse(['code' => 409, 'message' => 'Taken.'], Response::HTTP_CONFLICT);
            }
        );

        $body = $this->runBatch($closingKernel, 10_000);

        self::assertSame([1, 1], [$body->created, $body->failed]);
        self::assertSame(Response::HTTP_CONFLICT, $body->items[0]->error->code);
        self::assertSame('https://www.example.com/', $body->items[1]->link->url);
        self::assertTrue($entityManager->isOpen());
    }

    /**
     * Once the time of the call is spent, the links left are answered as errors, with the key of the first one.
     */
    public function testCreateSeveralLinksInTime(): void
    {
        $body = $this->runBatch(self::getContainer()->get(HttpKernelInterface::class), 0);

        self::assertSame([1, 1], [$body->created, $body->failed]);
        self::assertIsString($body->items[0]->link->options->apiKey);
        self::assertSame('https://www.example.com/', $body->items[1]->url);
        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $body->items[1]->error->code);
    }

    /**
     * An administrator keeps their rights for each link, so each one gets its own key.
     */
    public function testCreateSeveralLinksAsAdministrator(): void
    {
        $body = $this->call('create_links', [
            'links' => [['url' => 'https://www.google.com/'], ['url' => 'https://www.example.com/']],
            'apiManagement' => true
        ], self::ADMIN_HEADERS)['structuredContent'];

        self::assertCount(2, array_unique(array_filter([
            $body['items'][0]['link']['options']['apiKey'],
            $body['items'][1]['link']['options']['apiKey']
        ])));
    }

    public function testCreateSeveralLinksRefused(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->links->quotas->batchSize = 2;
        });

        $link = ['url' => 'https://' . HttpClientResponseFactory::UNREACHABLE_HOST . '/'];
        $problems = [
            'The argument "links" must hold 1 to 2 links.' => [$link, $link, $link],
            'The argument "links[0]" must be of type object.' => ['https://www.google.com/'],
            'The argument "links[1].url" is required.' => [$link, (object) []],
            'The argument "links[0].password" does not exist.' => [$link + ['password' => 'password123']]
        ];

        foreach ($problems as $text => $links) {
            self::assertSame($text, $this->call('create_links', ['links' => $links])['content'][0]['text']);
        }

        $result = $this->call('create_links', ['links' => []]);
        self::assertSame('The argument "links" must hold 1 to 2 links.', $result['content'][0]['text']);

        $result = $this->call('create_links', ['links' => [$link]]);
        self::assertTrue($result['isError']);
        self::assertSame(1, $result['structuredContent']['failed']);
    }

    public function testToolsWithoutKey(): void
    {
        $link = $this->call('inspect_link', ['identifier' => 'test1'])['structuredContent'];
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $link['url']);
        self::assertStringEndsWith('/redirect/test1', $link['shortUrl']);

        $image = $this->call('get_qr_code', ['identifier' => 'test1'])['content'][0];
        self::assertSame(['image', 'image/png'], [$image['type'], $image['mimeType']]);
        self::assertStringStartsWith("\x89PNG", (string) base64_decode($image['data'], true));

        self::assertTrue($this->call('get_qr_code', ['identifier' => 'test2'])['isError']);
    }

    /**
     * A link leaves the shared key for its own, then joins the key of the connection again.
     */
    public function testKeyTools(): void
    {
        $result = $this->call('create_link', [
            'url' => 'https://www.google.com/',
            'slug' => 'shared',
            'reminderEmail' => null
        ], self::OWNER_HEADERS);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        $shared = ['identifier' => 'shared'];
        $key = $this->call('detach_link', $shared, self::OWNER_HEADERS)['structuredContent']['options']['apiKey'];
        self::assertTrue($this->call('get_link', $shared, self::OWNER_HEADERS)['isError']);

        $result = $this->call('attach_link', $shared + ['apiKey' => $key], self::OWNER_HEADERS);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        $key = $this->call('detach_link', $shared, self::OWNER_HEADERS)['structuredContent']['options']['apiKey'];
        $result = $this->call('attach_link', $shared + ['apiKey' => $key, 'targetApiKey' => self::OWNER_KEY]);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        foreach (['test_webhook', 'test_mqtt'] as $tool) {
            $result = $this->call($tool, $shared, self::OWNER_HEADERS);
            self::assertTrue($result['structuredContent']['delivered'], $tool);
        }

        $id = $this->call('regenerate_id', $shared, self::OWNER_HEADERS)['structuredContent']['id'];
        $slug = $this->call('regenerate_slug', ['identifier' => $id], self::OWNER_HEADERS)['structuredContent']['slug'];
        self::assertNotSame('shared', $slug);

        $result = $this->call('request_trust', [
            'identifier' => $slug,
            'reason' => 'This link leads to the website of our association.'
        ], self::OWNER_HEADERS);
        self::assertFalse($result['isError'], $result['content'][0]['text']);
    }

    public function testClosedServer(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->mcp->enabled = false;
        });

        $body = $this->request('tools/list', headers: self::ADMIN_HEADERS);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertSame('The administrator has closed this instance to AI assistants.', $body['message']);
    }

    /**
     * Each tool whose route is reserved to the administrator says so, and each name has its tool.
     */
    /**
     * A prompt is offered while the connection may call its tools, and holds what the user typed.
     */
    public function testPrompts(): void
    {
        $listNames = fn (array $headers = []): array => array_column(
            $this->request('prompts/list', headers: $headers)['result']['prompts'],
            'name'
        );
        $linkPrompts = ['shorten_addresses', 'check_link', 'review_my_links', 'replace_leaked_link'];

        self::assertSame($linkPrompts, $listNames(self::ADMIN_HEADERS));

        $this->openEveryTool();

        self::assertSame($linkPrompts, $listNames());
        self::assertSame([...$linkPrompts, 'review_reports'], $listNames(self::ADMIN_HEADERS));

        $prompt = $this->request('prompts/get', [
            'name' => 'check_link',
            'arguments' => ['link' => ' my-link {link} ']
        ])['result'];
        self::assertSame('user', $prompt['messages'][0]['role']);
        self::assertStringEndsWith('Short link: my-link {link}', $prompt['messages'][0]['content']['text']);

        $problems = [
            'Unknown prompt.' => ['name' => 'review_reports'],
            'The arguments must be an object.' => ['name' => 'check_link', 'arguments' => 'x'],
            'The argument "link" is required, as text.' => ['name' => 'check_link', 'arguments' => ['link' => ' ']],
            'The argument "days" does not exist.' => ['name' => 'review_my_links', 'arguments' => ['days' => '7']]
        ];

        foreach ($problems as $text => $params) {
            $error = $this->request('prompts/get', $params)['error'];
            self::assertSame([McpError::INVALID_PARAMS, $text], [$error['code'], $error['message']]);
        }

        self::assertSame('Unknown prompt.', $this->request('prompts/get')['error']['message']);
    }

    /**
     * The read-only mode closes the tools that write, though they stay ticked.
     */
    public function testReadOnlyMode(): void
    {
        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->mcp->tools = AssistantTool::values();
            $settings->website->mcp->readOnly = true;
        });

        $tools = $this->request('tools/list', headers: self::ADMIN_HEADERS)['result']['tools'];
        self::assertCount(14, $tools);

        foreach ($tools as $tool) {
            self::assertTrue($tool['annotations']['readOnlyHint'], $tool['name']);
        }

        $call = ['name' => 'create_link', 'arguments' => ['url' => 'https://www.google.com/']];
        $body = $this->request('tools/call', $call, self::ADMIN_HEADERS);
        self::assertSame('The administrator has closed this tool.', $body['error']['message']);
        self::assertFalse($this->call('get_link', ['identifier' => 'test1'], self::OWNER_HEADERS)['isError']);

        self::assertNotContains('shorten_addresses', array_column(
            $this->request('prompts/list')['result']['prompts'],
            'name'
        ));
    }

    /**
     * An access key opens its own tools only, among those of the instance, and two keys the tools they share.
     */
    public function testToolsOfAnAccessKey(): void
    {
        $this->openEveryTool();

        $create = fn (array $tools, array $headers = self::ADMIN_HEADERS): string => $this->call('create_access_key', [
            'name' => 'Assistant',
            'capabilities' => ['captcha_bypass'],
            'assistantTools' => $tools
        ], $headers)['structuredContent']['key'];
        $listNames = fn (array $headers): array => array_column(
            $this->request('tools/list', headers: $headers)['result']['tools'],
            'name'
        );

        $linkKey = ['HTTP_X_RVN_API_KEY' => $create(['create_link', 'get_link', 'search_links'])];
        self::assertSame(['create_link', 'get_link'], $listNames($linkKey));
        self::assertSame(['create_link', 'get_link', 'search_links'], $listNames($linkKey + self::ADMIN_HEADERS));

        $call = ['name' => 'delete_link', 'arguments' => ['identifier' => 'test1']];
        $body = $this->request('tools/call', $call, $linkKey + self::OWNER_HEADERS);
        self::assertSame('The administrator has closed this tool.', $body['error']['message']);
        self::assertFalse($this->call('get_link', ['identifier' => 'test1'], $linkKey + self::OWNER_HEADERS)['isError']);

        $this->client->request('POST', '/v1/access-key', server: self::ADMIN_HEADERS + self::JSON_HEADERS, content: (string) json_encode([
            'name' => 'Moderator',
            'capabilities' => ['admin'],
            'assistantTools' => ['list_reports', 'get_link']
        ]));
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);
        $adminKey = ['HTTP_Authorization' => 'Bearer ' . $body['key']];

        self::assertSame(['get_link', 'list_reports'], $listNames($adminKey));
        self::assertSame(['get_link'], $listNames($adminKey + $linkKey));

        $otherKey = ['HTTP_X_RVN_API_KEY' => $create(['delete_link'])];
        self::assertSame([], $listNames($adminKey + $otherKey));

        $result = $this->call('set_link_state', [
            'identifier' => 'test1',
            'enabled' => false,
            'apiKey' => $body['key']
        ]);
        self::assertTrue($result['isError']);
        self::assertStringStartsWith('The argument "apiKey" takes a management key.', $result['content'][0]['text']);

        self::changeSettings(static function (InstanceSettings $settings): void {
            $settings->website->mcp->tools = ['create_link'];
        });
        self::assertSame(['create_link'], $listNames($linkKey));
    }

    public function testCatalogue(): void
    {
        $tools = McpToolCatalogue::all();

        self::assertEqualsCanonicalizing(AssistantTool::cases(), array_column($tools, 'name'));

        foreach ($tools as $tool) {
            $route = new ReflectionClass($tool->action)->getAttributes(Route::class)[0]->newInstance();
            $credentials = $route->defaults[OriginListener::CREDENTIALS_ROUTE] ?? null;

            if ($credentials === OriginListener::ADMIN_API_KEY) {
                self::assertTrue($tool->name->isAdministrator(), $tool->name->value);
            }

            $hints = $tool->describe()['annotations'];
            self::assertSame($tool->name->isReadOnly(), $hints['readOnlyHint'], $tool->name->value);
        }

        self::assertSame(
            array_column(array_filter(
                AssistantTool::cases(),
                static fn (AssistantTool $tool): bool => !$tool->isAdministrator()
            ), 'value'),
            McpSettings::DEFAULT_TOOLS
        );
    }

    /**
     * An open administrator tool still takes the administrator key, on the connection.
     */
    public function testAdministratorAccess(): void
    {
        $this->openEveryTool();

        $names = array_column($this->request('tools/list')['result']['tools'], 'name');
        self::assertSame(McpSettings::DEFAULT_TOOLS, $names);

        $names = array_column($this->request('tools/list', headers: self::ADMIN_HEADERS)['result']['tools'], 'name');
        self::assertStringNotContainsString('"properties":[]', (string) $this->client->getResponse()->getContent());
        self::assertCount(count(AssistantTool::cases()), $names);

        foreach (AssistantTool::cases() as $tool) {
            if (!$tool->isAdministrator()) {
                continue;
            }

            $arguments = array_intersect_key([
                'release_slug' => ['slug' => 'test'],
                'review_report' => ['id' => 'x', 'status' => 'accepted'],
                'review_trust_request' => ['id' => 'x', 'status' => 'accepted'],
                'create_access_key' => ['name' => 'x', 'capabilities' => ['private_api']],
                'update_access_key' => ['id' => 'x'],
                'revoke_access_key' => ['id' => 'x'],
                'send_test_email' => ['email' => 'jane@domain.com']
            ], [$tool->value => true])[$tool->value] ?? [];

            $text = $this->call($tool->value, $arguments)['content'][0]['text'];
            self::assertStringContainsString('"code":401', $text, $tool->value);

            $text = $this->call($tool->value, $arguments, self::OWNER_HEADERS)['content'][0]['text'];
            self::assertStringContainsString('"code":403', $text, $tool->value);
        }

        $result = $this->call('list_reports', ['apiKey' => AccessKeyFixture::ADMIN_KEY]);
        self::assertSame('The argument "apiKey" does not exist.', $result['content'][0]['text']);
    }

    public function testAdministratorTools(): void
    {
        $this->openEveryTool();

        $found = $this->call('search_links', ['query' => 'test1'], self::ADMIN_HEADERS)['structuredContent'];
        self::assertSame('test1', $found['items'][0]['slug']);
        self::assertStringEndsWith('/redirect/test1', $found['items'][0]['shortUrl']);

        $found = $this->call('search_links', [
            'state' => 'disabled',
            'sort' => 'oldest'
        ], self::ADMIN_HEADERS)['structuredContent'];
        self::assertNotContains(true, array_column($found['items'], 'enabled'));

        $statistics = $this->call('get_statistics', ['days' => 7], self::ADMIN_HEADERS)['structuredContent'];
        self::assertSame(7, $statistics['period']['days']);

        $report = $this->call('report_link', ['identifier' => 'test1', 'reason' => 'This link leads to a fake shop.']);
        self::assertFalse($report['isError'], $report['content'][0]['text']);

        $reports = $this->call('list_reports', [], self::ADMIN_HEADERS)['structuredContent'];
        self::assertStringEndsWith(
            '/redirect/' . $reports['items'][0]['link']['slug'],
            $reports['items'][0]['link']['shortUrl']
        );

        $review = $this->call('review_report', [
            'id' => $reports['items'][0]['id'],
            'status' => 'rejected',
            'trusted' => false
        ], self::ADMIN_HEADERS);
        self::assertFalse($review['isError'], $review['content'][0]['text']);

        $unknown = ['id' => '0196cb17-b0f8-7e9c-b381-ef17aa05f3d9', 'status' => 'accepted'];
        $review = $this->call('review_trust_request', $unknown, self::ADMIN_HEADERS);
        self::assertStringContainsString('"code":404', $review['content'][0]['text']);

        $link = $this->call('create_link', [
            'url' => 'https://www.example.com/',
            'apiManagement' => true
        ], self::ADMIN_HEADERS)['structuredContent'];
        $request = $this->call('request_trust', [
            'identifier' => $link['slug'],
            'apiKey' => $link['options']['apiKey'],
            'reason' => 'This link leads to the website of our association.'
        ]);
        self::assertFalse($request['isError'], $request['content'][0]['text']);

        $requests = $this->call('list_trust_requests', [], self::ADMIN_HEADERS)['structuredContent'];
        $review = $this->call('review_trust_request', [
            'id' => $requests['items'][0]['id'],
            'status' => 'accepted'
        ], self::ADMIN_HEADERS);
        self::assertFalse($review['isError'], $review['content'][0]['text']);

        $key = $this->call('create_access_key', [
            'name' => 'Script',
            'capabilities' => ['captcha_bypass']
        ], self::ADMIN_HEADERS)['structuredContent'];
        $renamed = $this->call('update_access_key', [
            'id' => $key['id'],
            'name' => 'Renamed script',
            'capabilities' => ['rate_limit_bypass']
        ], self::ADMIN_HEADERS)['structuredContent'];
        self::assertSame('Renamed script', $renamed['name']);

        $escalations = [
            'create_access_key' => ['name' => 'Script', 'capabilities' => ['captcha_bypass', 'admin']],
            'update_access_key' => ['id' => $key['id'], 'capabilities' => ['admin']]
        ];

        foreach ($escalations as $tool => $arguments) {
            $result = $this->call($tool, $arguments, self::ADMIN_HEADERS);
            self::assertTrue($result['isError']);
            self::assertMatchesRegularExpression(
                '/^The argument "capabilities\[\d]" must be one of: private_api, /',
                $result['content'][0]['text']
            );
        }

        $keys = $this->call('list_access_keys', [], self::ADMIN_HEADERS)['structuredContent']['items'];
        $ids = array_column($keys, 'id', 'name');

        foreach (['update_access_key' => ['expiresAt' => ''], 'revoke_access_key' => []] as $tool => $arguments) {
            $result = $this->call($tool, ['id' => $ids['admin']] + $arguments, self::ADMIN_HEADERS);
            self::assertSame(
                'An administrator key is only changed or revoked on the website.',
                $result['content'][0]['text']
            );

            $uuid = Uuid::fromString($ids['admin']);

            foreach ([$uuid->toBase32(), $uuid->toBase58()] as $id) {
                $result = $this->call($tool, ['id' => $id] + $arguments, self::ADMIN_HEADERS);
                self::assertSame(
                    'The argument "id" must be a UUID, as the list gives it.',
                    $result['content'][0]['text']
                );
            }
        }

        $result = $this->call('update_access_key', ['id' => $ids['expired'], 'expiresAt' => ''], self::ADMIN_HEADERS);
        self::assertStringContainsString('This access key has expired', $result['content'][0]['text']);

        self::assertFalse($this->call('revoke_access_key', ['id' => $key['id']], self::ADMIN_HEADERS)['isError']);
        self::assertStringContainsString(
            $key['id'],
            $this->call('list_access_keys', [], self::ADMIN_HEADERS)['content'][0]['text']
        );
    }

    /**
     * An assistant changes the settings, but opens no tool to itself.
     */
    public function testSettingsTools(): void
    {
        $this->openEveryTool();

        $settings = $this->call('get_settings', [], self::ADMIN_HEADERS)['structuredContent']['settings'];
        $managementKeys = ['graceDays' => 20] + $settings['managementKeys'];

        $result = $this->call('update_settings', [
            'webhooks' => false,
            'managementKeys' => $managementKeys
        ], self::ADMIN_HEADERS)['structuredContent'];

        self::assertFalse($result['features']['webhooks']);
        self::assertSame(20, $result['settings']['managementKeys']['graceDays']);

        foreach (['mcp' => ['tools' => []], 'managementKeys' => ['a']] as $name => $value) {
            $result = $this->call('update_settings', [$name => $value], self::ADMIN_HEADERS);
            self::assertStringStartsWith(sprintf('The argument "%s"', $name), $result['content'][0]['text']);
        }

        $closedSettings = [
            'captcha', 'rateLimits', 'privacy', 'smtp', 'operatorWebhook', 'operatorMqtt', 'analytics', 'safeBrowsing',
            'privateApi', 'trustedDomains', 'frontendUrl', 'mqttTlsPortsOnly', 'reservedSlugs', 'targetCheck',
            'customSlugs', 'reports', 'linkQuotas', 'unvisitedLinks', 'legal'
        ];

        foreach ($closedSettings as $name) {
            $result = $this->call('update_settings', [$name => $settings[$name] ?? null], self::ADMIN_HEADERS);
            self::assertSame(
                sprintf('The argument "%s" does not exist.', $name),
                $result['content'][0]['text']
            );
        }

        $result = $this->call('update_settings', ['statistics' => (object) []], self::ADMIN_HEADERS);
        self::assertFalse($result['isError'], $result['content'][0]['text']);
    }
}
