<script lang="ts">
    /**
     * Note beside a form on a wide screen, and under it otherwise: a small title over muted text that helps without
     * being needed to fill the form in. It has no frame, so the card of the form stays the only one.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import Heading from "flowbite-svelte/Heading.svelte";

    let { title, children }: { title: string; children: Snippet } = $props();

    const titleId = $props.id();
</script>

<aside class="mt-6 max-w-reading text-sm text-zinc-600 dark:text-zinc-400" aria-labelledby={titleId}>
    <Heading class="mb-2 text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>{title}</Heading>

    {@render children()}
</aside>
