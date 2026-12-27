<script lang="ts">
    /**
     * Command to run on the server, or an address to paste in another application, in mono in a box, with a button
     * copying it. A long command wraps between its words, and never at the hyphens of an option, unless the word alone is
     * wider than the box. A text of several lines, such as a configuration, keeps its lines and its indentation.
     * Flowbite has no code block, so the box is hand-written.
     *
     * @author Claude
     */
    import CopyButton from "./CopyButton.svelte";
    import * as m from "#lib/locales/messages.js";

    let { command, label = m.common_copy_command() }: { command: string; label?: string } = $props();
</script>

<div class="flex min-w-0 items-stretch gap-2">
    <code class="flex min-w-0 flex-1 items-center rounded-md border border-zinc-200 bg-zinc-50 px-3 font-mono text-sm text-zinc-950 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-50">
        {#if command.includes( "\n" )}
            <span class="min-w-0 py-2 wrap-anywhere whitespace-pre-wrap">{command}</span>
        {:else}
            <span class="min-w-0 py-1.25 wrap-anywhere">
                {#each command.split( " " ) as word, index ( index )}
                    {index > 0 ? " " : ""}<span class="inline-block max-w-full">{word}</span>
                {/each}
            </span>
        {/if}
    </code>

    <CopyButton text={command} {label} iconOnly />
</div>
