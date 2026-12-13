<script lang="ts">
    /**
     * Row of key figures, each a label over its value and, when it has one, a short detail such as the date of a
     * peak. A description list, split by hairlines rather than boxed in cards of their own, since it already sits in a
     * card.
     *
     * @author Claude
     */
    let { items }: { items: { label: string; value: string; detail?: string }[] } = $props();
</script>

<dl class="grid grid-cols-2 gap-px overflow-hidden rounded-lg bg-zinc-200 sm:grid-cols-4 dark:bg-zinc-800">
    {#each items as item ( item.label )}
        <div class="grid content-start gap-1 bg-white px-4 py-3 dark:bg-zinc-900">
            <dt class="text-sm text-zinc-600 dark:text-zinc-400">{item.label}</dt>

            <dd class="text-2xl font-semibold tracking-tight text-zinc-950 tabular-nums dark:text-zinc-50">{item.value}</dd>

            {#if item.detail}
                <dd class="text-sm text-zinc-600 dark:text-zinc-400">{item.detail}</dd>
            {/if}
        </div>
    {/each}
</dl>
