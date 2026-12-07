<script lang="ts">
    /**
     * Main title of a page, optionally opened by a coloured keyword on its own line, as the Next.js site did with
     * its "Thank you!". The keyword is part of the `<h1>`, so the accessible name reads it before the title; the
     * space ending the keyword keeps the two apart once the line break is gone. A focusable title can receive the
     * focus from a script, such as a step of the shortener replacing the previous one, without entering the tab order.
     *
     * @author Claude
     */
    import Heading from "flowbite-svelte/Heading.svelte";
    import { KEYWORD_TONES, type KeywordTone } from "#lib/config/keywords.js";

    let {
        title,
        keyword,
        tone = "rose",
        class: className = "",
        id,
        focusable = false
    }: {
        title: string;
        keyword?: string;
        tone?: KeywordTone;
        class?: string;
        id?: string;
        focusable?: boolean;
    } = $props();

    const baseClass = [
        "text-3xl leading-tight font-semibold tracking-tight text-balance",
        "text-zinc-950 dark:text-zinc-50"
    ].join( " " );
</script>

<Heading
    class={`${ baseClass } ${ className }`}
    tag="h1"
    {id}
    tabindex={focusable ? -1 : undefined}
>
    {#if keyword}
        <span class={`block ${ KEYWORD_TONES[ tone ] }`}>{`${ keyword } `}</span>
    {/if}
    {title}
</Heading>
