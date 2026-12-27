<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp;

use App\Domain\Instance\Enum\AssistantTool;

/**
 * Request the user picks in their assistant, often as a slash command, instead of typing it: the server writes the text
 *  and the assistant answers it with the tools.
 *
 * @author Claude
 */
final readonly class McpPrompt
{
    /**
     * @param list<AssistantTool> $tools Tools the text relies on: without one of them, the prompt is not offered.
     * @param array<string, string> $arguments Description of each argument, all required.
     * @param string $text Request sent to the assistant, where `{name}` stands for the argument of that name.
     *
     * @author Claude
     */
    public function __construct(
        public string $name,
        private string $title,
        private string $description,
        public array $tools,
        private array $arguments,
        private string $text
    ) {
    }

    /**
     * Describes the prompt as `prompts/list` answers it.
     *
     * @return array<string, mixed>
     *
     * @author Claude
     */
    public function describe(): array
    {
        $arguments = [];

        foreach ($this->arguments as $name => $description) {
            $arguments[] = ['name' => $name, 'description' => $description, 'required' => true];
        }

        return [
            'name' => $this->name,
            'title' => $this->title,
            'description' => $this->description,
            'arguments' => $arguments
        ];
    }

    /**
     * Finds what is wrong with the arguments: one missing, empty, unknown or no text.
     *
     * @param array<array-key, mixed> $arguments
     * @return string|null Null when nothing is.
     *
     * @author Claude
     */
    public function findProblem(array $arguments): ?string
    {
        foreach (array_keys($this->arguments) as $name) {
            $value = $arguments[$name] ?? null;

            if (!is_string($value) || trim($value) === '') {
                return sprintf('The argument "%s" is required, as text.', $name);
            }
        }

        $unknown = array_key_first(array_diff_key($arguments, $this->arguments));

        return $unknown !== null ? sprintf('The argument "%s" does not exist.', $unknown) : null;
    }

    /**
     * Writes the request, as `prompts/get` answers it.
     *
     * @param array<array-key, mixed> $arguments Arguments findProblem() accepts.
     * @return array<string, mixed>
     *
     * @author Claude
     */
    public function write(array $arguments): array
    {
        $values = [];

        foreach (array_filter($arguments, 'is_string') as $name => $value) {
            $values[sprintf('{%s}', $name)] = trim($value);
        }

        return [
            'description' => $this->description,
            'messages' => [
                ['role' => 'user', 'content' => ['type' => 'text', 'text' => strtr($this->text, $values)]]
            ]
        ];
    }
}
