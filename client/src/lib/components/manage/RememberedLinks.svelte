<script lang="ts">
    /**
     * Links remembered on this device, above the sign-in of a creator: each one opens with its stored key in one
     * click, or is forgotten. A key the API refuses (replaced elsewhere, or expired) shows its refusal under the
     * fields, as a typed one does. Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one
     * is a labelled `<section>`.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { remembered, type RememberedLink } from "#lib/state/remembered.svelte.js";

    let { busy = false, onopen }: { busy?: boolean; onopen: ( entry: RememberedLink ) => void } = $props();

    const titleId = $props.id();

    /**
     * Forgets a link, then moves the focus to the title of the list, or of the page once the list is gone.
     *
     * @param id UUID of the link.
     * @author Claude
     */
    const forget = async ( id: string ): Promise<void> =>
    {
        remembered.forget( id );
        await tick();

        const title = document.getElementById( titleId ) ?? document.querySelector( "h1" );

        title?.focus();
    };
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId} tabindex={-1}>
            {m.manage_remembered_title()}
        </Heading>
    </div>

    <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
        {#each remembered.links as entry ( entry.id )}
            <li class="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2.5">
                <span class="min-w-0 flex-1 truncate max-sm:wrap-anywhere max-sm:whitespace-normal font-mono text-sm font-medium text-zinc-950 dark:text-zinc-50" title={entry.slug}>{entry.slug}</span>

                <div class="flex gap-1.5">
                    <Button
                        class="min-h-11 gap-1.5 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        disabled={busy}
                        onclick={() => onopen( entry )}
                        aria-label={m.manage_remembered_open_label( { slug: entry.slug } )}
                    >
                        <Icon name="key" class="size-3.5" />
                        {m.manage_remembered_open()}
                    </Button>

                    <Button
                        class="min-h-11 gap-1.5 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        onclick={() => forget( entry.id )}
                        aria-label={m.manage_remembered_forget_label( { slug: entry.slug } )}
                    >
                        <Icon name="trash" class="size-3.5" />
                        {m.manage_remembered_forget()}
                    </Button>
                </div>
            </li>
        {/each}
    </ul>
</section>
