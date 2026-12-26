<script lang="ts" module>
    /**
     * Key figure of the row, with a button that acts on it when it has one.
     *
     * @author Claude
     */
    export type Figure = { label: string; value: string; detail?: string; action?: { label: string; run: () => void } };
</script>

<script lang="ts">
    /**
     * Row of key figures, each a label over its value and, when it has one, a short detail such as the date of a peak,
     * or a button that acts on it. A description list, split by hairlines rather than boxed in cards of their own,
     * since it already sits in a card.
     *
     * @author Claude
     */
    import Button from "flowbite-svelte/Button.svelte";

    let { items }: { items: Figure[] } = $props();
</script>

<dl class="grid grid-cols-2 gap-px overflow-hidden rounded-lg bg-zinc-200 sm:grid-cols-4 dark:bg-zinc-800">
    {#each items as item ( item.label )}
        <div class="grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-1 bg-white px-4 py-3 max-sm:px-3 dark:bg-zinc-900">
            <dt class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{item.label}</dt>

            <dd class="text-2xl font-semibold tracking-tight wrap-anywhere text-zinc-950 tabular-nums dark:text-zinc-50">{item.value}</dd>

            {#if item.detail}
                <dd class="text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">{item.detail}</dd>
            {/if}

            {#if item.action}
                <dd class="mt-1">
                    <Button class="min-h-11 max-w-full wrap-anywhere sm:min-h-0" size="xs" color="alternative" onclick={item.action.run}>{item.action.label}</Button>
                </dd>
            {/if}
        </div>
    {/each}
</dl>
