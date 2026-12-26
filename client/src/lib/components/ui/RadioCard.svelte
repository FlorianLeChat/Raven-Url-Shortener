<script lang="ts" generics="T extends string | number">
    /**
     * Choice of a radio group drawn as a card: a title and an optional line of help beside the radio, the whole card being its
     * label. The selected card takes a primary border on a primary tint.
     *
     * @author Claude
     */
    import Radio from "flowbite-svelte/Radio.svelte";

    let {
        group = $bindable(),
        name,
        value,
        title,
        help
    }: { group: T; name: string; value: T; title: string; help?: string } = $props();

    const isSelected = $derived( group === value );
</script>

<Radio
    class="mt-0.5 shrink-0"
    classes={{
        label: [
            "items-start gap-2.5 rounded-lg border p-3",
            isSelected ? "border-primary-600 bg-primary-50 dark:bg-primary-950/40" : "border-zinc-200 dark:border-zinc-700"
        ]
    }}
    {name}
    {value}
    bind:group
>
    <span class="min-w-0 wrap-anywhere">
        <span class="block text-sm font-medium text-balance">{title}</span>

        {#if help}
            <span class="block max-w-reading text-xs font-normal text-zinc-600 dark:text-zinc-400">{help}</span>
        {/if}
    </span>
</Radio>
