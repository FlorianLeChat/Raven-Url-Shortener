<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use stdClass;
use Exception;
use App\Infrastructure\Logging\ToolCall;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Stopwatch\Stopwatch;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Infrastructure\Http\AdminApiKeyListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use App\Domain\Instance\Port\InstanceSettingsRepository;

/**
 * Creates the links of a `create_links` call one by one, each in its own sub-request, as the website does: each one
 *  counts in the quotas, and one refused does not cancel the others.
 *
 * @author Claude
 */
final readonly class McpLinkBatch
{
    /**
     * Most links in a call, whatever the administrator lets the website shorten at once: the API checks each address in
     *  turn, and the client waits for the last one.
     *
     * @author Claude
     */
    public const int MAX_LINKS = 10;

    /**
     * Time after which no other link is started, in milliseconds. PHP stops a request after 30 seconds, which would lose
     *  the management key of the links already created. The last link may take up to 19 more: 5 for its address, 5 for
     *  Google Safe Browsing, 3 for its webhook and 6 for its MQTT broker.
     *
     * @author Claude
     */
    private const int TIME_BUDGET = 10_000;

    /**
     * Error of a link the call had no time left for.
     *
     * @author Claude
     */
    private const array NOT_STARTED = [
        'code' => Response::HTTP_SERVICE_UNAVAILABLE,
        'message' => 'This address was not tried, as the call took too long. Send it again in another call, with the'
            . ' management key of the links already created, if they have one, as "apiKey".'
    ];

    public function __construct(
        private HttpKernelInterface $kernel,
        private McpRequestFactory $requests,
        private ManagerRegistry $managerRegistry,
        private EntityManagerInterface $entityManager,
        private InstanceSettingsRepository $settings,
        private int $timeBudget = self::TIME_BUDGET
    ) {
    }

    /**
     * Lists the links of a call whose arguments follow the schema of the tool.
     *
     * @param array<array-key, mixed> $arguments
     * @return list<array<string, mixed>>
     *
     * @author Claude
     */
    private static function getLinks(array $arguments): array
    {
        /** @var list<array<string, mixed>> */
        return $arguments['links'];
    }

    /**
     * Finds whether the call holds too few or too many links.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @author Claude
     */
    public function findProblem(array $arguments): ?string
    {
        $count = count(self::getLinks($arguments));
        $limit = min(self::MAX_LINKS, $this->settings->get()->links->quotas->batchSize);

        return $count < 1 || $count > $limit ? sprintf('The argument "links" must hold 1 to %d links.', $limit) : null;
    }

    /**
     * Reads the key issued with a new link, null when the link joined one or has none.
     *
     * @author Claude
     */
    private static function readKey(mixed $link): ?string
    {
        $options = $link instanceof stdClass ? $link->options ?? null : null;
        $apiKey = $options instanceof stdClass ? $options->apiKey ?? null : null;

        return is_string($apiKey) ? $apiKey : null;
    }

    /**
     * Empties the entity manager, so nothing of a refused link is saved with the next. A slug another request took in
     *  the meantime makes the database refuse the link, which closes the manager: it is then opened again, or every
     *  link left would fail.
     *
     * @author Claude
     */
    private function resetEntityManager(): void
    {
        if ($this->entityManager->isOpen()) {
            $this->entityManager->clear();

            return;
        }

        $this->managerRegistry->resetManager();
    }

    /**
     * Creates the links. The first one created takes the options held by the management key (see
     *  McpSchema::describeKeyOptions()), and the next ones join its key: the user gets a single key, once. An
     *  administrator would lose their rights by sending that key in place of theirs: each of their links gets its own.
     *  Once the time budget is spent, the remaining links are answered as errors, to send again.
     *
     * @param array<array-key, mixed> $arguments
     * @return stdClass&object{items: list<stdClass>, created: int, failed: int}
     * @throws Exception
     *
     * @author Claude
     */
    public function create(Request $request, McpTool $tool, array $arguments): stdClass
    {
        $items = [];
        $timer = new Stopwatch(true)->start('link_batch');
        $created = 0;
        $status = Response::HTTP_CREATED;
        $shared = array_diff_key($arguments, ['links' => true]);
        $isAdmin = $request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN);
        $sharesKey = !$isAdmin || isset($shared['apiKey']);

        foreach (self::getLinks($arguments) as $link) {
            if ($items !== [] && $timer->getDuration() >= $this->timeBudget) {
                $items[] = (object) ['url' => $link['url'], 'error' => (object) self::NOT_STARTED];

                continue;
            }

            $toolRequest = $this->requests->create($request, $tool, $link + $shared);
            $response = $this->kernel->handle($toolRequest, HttpKernelInterface::SUB_REQUEST);
            $this->resetEntityManager();

            $body = json_decode((string) $response->getContent());
            $isCreated = $response->isSuccessful();
            $status = max($status, $response->getStatusCode());
            $items[] = (object) ['url' => $link['url'], $isCreated ? 'link' : 'error' => $body];
            $created += $isCreated ? 1 : 0;

            if ($isCreated && $sharesKey) {
                $shared = array_diff_key($shared, McpSchema::describeKeyOptions());
                $shared['apiKey'] = self::readKey($body) ?? $shared['apiKey'] ?? null;
            }
        }

        ToolCall::record($request, $tool->name, $status);

        return (object) ['items' => $items, 'created' => $created, 'failed' => count($items) - $created];
    }
}
