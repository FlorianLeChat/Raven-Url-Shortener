<script lang="ts">
    /**
     * One question of the help page: a heading that folds and unfolds its answer. The answer stays in the page while
     * folded, so it is prerendered. An anchor can lead to the question.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import AccordionItem from "flowbite-svelte/AccordionItem.svelte";

    let {
        id,
        title,
        level = "h2",
        open = $bindable(),
        children
    }: {
        id: string;
        title: string;
        level?: "h2" | "h3";
        open: boolean;
        children: Snippet;
    } = $props();
</script>

<div {id}>
    <AccordionItem
        headingTag={level}
        transitionType="none"
        classes={{
            button: "min-h-11 gap-4 rounded-none border-zinc-200 py-3.5 text-start text-base text-zinc-950 hover:text-primary-700 group-first:rounded-none dark:border-zinc-800 dark:text-zinc-50 dark:hover:text-primary-400",
            content: "grid max-w-reading gap-3 border-zinc-200 py-4 text-zinc-700 dark:border-zinc-800 dark:text-zinc-300 [&>p]:text-zinc-700 dark:[&>p]:text-zinc-300"
        }}
        bind:open
    >
        {#snippet header()}
            <span class="min-w-0 wrap-anywhere">{title}</span>
        {/snippet}

        {#snippet arrowup()}
            <Icon name="chevronUp" class="size-4 shrink-0" />
        {/snippet}

        {#snippet arrowdown()}
            <Icon name="chevronDown" class="size-4 shrink-0" />
        {/snippet}

        {@render children()}
    </AccordionItem>
</div>
