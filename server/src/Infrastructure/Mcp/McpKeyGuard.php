<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use Symfony\Component\Uid\Uuid;
use Psr\Cache\InvalidArgumentException;
use App\Domain\AccessKey\Entity\AccessKey;
use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\HttpFoundation\Request;
use App\Infrastructure\Security\AccessKeyCache;
use App\Infrastructure\Http\AdminApiKeyListener;
use App\Domain\AccessKey\Enum\AccessKeyCapability;
use App\Infrastructure\Persistence\Repository\DoctrineAccessKeyRepository;

/**
 * Refuses the calls that would get around the limits of the assistants with an access key, which the API itself allows.
 *
 * @author Claude
 */
final readonly class McpKeyGuard
{
    public function __construct(
        private AccessKeyCache $accessKeyCache,
        private DoctrineAccessKeyRepository $repository
    ) {
    }

    /**
     * Tells whether the identifier is the one of an administrator key.
     *
     * @author Claude
     */
    private function isAdminKey(string $id): bool
    {
        $accessKey = $this->repository->find($id);

        return $accessKey instanceof AccessKey
            && in_array(AccessKeyCapability::Admin->value, $accessKey->capabilities, true);
    }

    /**
     * Finds why the identifier given is refused. The sub-request of a tool skips the pattern of its route, and Doctrine
     *  also reads a UUID in base 32 or base 58: only the form the API itself accepts goes through. Only an
     *  administrator learns the reason: the others get the refusal of the route.
     *
     * @param array<array-key, mixed> $arguments
     *
     * @author Claude
     */
    private function findIdProblem(Request $request, McpTool $tool, array $arguments): ?string
    {
        $id = $arguments['id'] ?? null;

        if (!is_string($id) || !$request->attributes->getBoolean(AdminApiKeyListener::IS_ADMIN)) {
            return null;
        }

        if (!Uuid::isValid($id)) {
            return 'The argument "id" must be a UUID, as the list gives it.';
        }

        $changesKey = in_array($tool->name, [AssistantTool::UpdateAccessKey, AssistantTool::RevokeAccessKey], true);

        return $changesKey && $this->isAdminKey($id)
            ? 'An administrator key is only changed or revoked on the website.'
            : null;
    }

    /**
     * Finds why a call is refused. An access key given as `apiKey` would open the tools its own list closes, since only
     *  the keys of the connection are checked against that list. An assistant tricked by a text it reads would extend
     *  an administrator key, or lock an administrator out by revoking theirs.
     *
     * @param array<array-key, mixed> $arguments
     * @return string|null Null when the call may run.
     * @throws InvalidArgumentException When the cache refuses the key, which never happens with a hash.
     *
     * @author Claude
     */
    public function findProblem(Request $request, McpTool $tool, array $arguments): ?string
    {
        $apiKey = $arguments['apiKey'] ?? null;

        if (is_string($apiKey) && $this->accessKeyCache->findActive($apiKey) !== null) {
            return 'The argument "apiKey" takes a management key. An access key is only sent by the connection.';
        }

        return $this->findIdProblem($request, $tool, $arguments);
    }
}
