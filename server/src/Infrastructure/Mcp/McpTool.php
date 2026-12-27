<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use ReflectionClass;
use App\Domain\Instance\Enum\AssistantTool;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tool an AI assistant can call: what it reads about it, and the action of the API that runs it (see McpToolCaller).
 *
 * @phpstan-import-type Schema from McpSchema
 *
 * @author Claude
 */
final readonly class McpTool
{
    /**
     * @param class-string $action Action of the API running the tool. AssistantTool::isAdministrator() must be true for one of
     *  the administrator: AdminRouteListener then guards it.
     * @param array<string, Schema> $properties JSON Schema of each argument.
     * @param list<string> $required Arguments a call must give.
     * @param class-string|null $keyAction Action running the tool instead when the call names no link, for a tool that
     *  then reads the management key. It takes its arguments the same way.
     *
     * @author Claude
     */
    public function __construct(
        public AssistantTool $name,
        private string $title,
        private string $description,
        public string $action,
        private array $properties,
        private array $required,
        private McpHints $hints,
        private ?string $keyAction = null
    ) {
    }

    /**
     * Finds the action running a call.
     *
     * @param array<array-key, mixed> $arguments
     * @return class-string
     *
     * @author Claude
     */
    public function findAction(array $arguments): string
    {
        return $this->keyAction !== null && !array_key_exists('identifier', $arguments)
            ? $this->keyAction
            : $this->action;
    }

    /**
     * Tells whether the action reads its arguments in the query string, as its route takes `GET` requests, or in the
     *  body.
     *
     * @author Claude
     */
    public function readsQuery(): bool
    {
        $route = new ReflectionClass($this->action)->getAttributes(Route::class)[0]->newInstance();

        return $route->methods === ['GET'];
    }

    /**
     * Describes the tool as `tools/list` answers it.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    public function describe(): array
    {
        $outputSchema = McpOutputSchema::find($this->name);

        return [
            'name' => $this->name->value,
            'title' => $this->title,
            'description' => $this->description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) $this->properties,
                'required' => $this->required,
                'additionalProperties' => false
            ],
            'annotations' => $this->hints->describe()
        ] + ($outputSchema !== null ? ['outputSchema' => $outputSchema] : []);
    }

    /**
     * Finds what is wrong with the arguments of a call (see McpSchema).
     *
     * @param array<array-key, mixed> $arguments
     * @return string|null Null when nothing is.
     *
     * @author Claude
     */
    public function findProblem(array $arguments): ?string
    {
        return McpSchema::findProblem($arguments, $this->properties, $this->required);
    }
}
