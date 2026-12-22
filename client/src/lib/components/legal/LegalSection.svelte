<script lang="ts">
    /**
     * One titled section of a legal page: an `<h2>` over its paragraphs and lists, each held to about 75 characters
     * a line, which an anchor can lead to. Flowbite `P` paints its text in `gray-900` and white, the colour of a heading: the section gives its
     * paragraphs the body tone back with a child selector, which outranks the single class of the library.
     *
     * @author Claude
     */
    import type { Snippet } from "svelte";
    import Heading from "flowbite-svelte/Heading.svelte";

    let { id, title, children }: { id?: string; title: string; children: Snippet } = $props();

    const titleId = $props.id();
</script>

<section
    class="grid gap-3 text-zinc-700 *:max-w-[34rem] dark:text-zinc-300 [&>p]:text-zinc-700 dark:[&>p]:text-zinc-300"
    {id}
    aria-labelledby={titleId}
>
    <Heading class="text-xl font-semibold tracking-tight text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>{title}</Heading>

    {@render children()}
</section>
