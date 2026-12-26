<script lang="ts">
    /**
     * Lead under the title of a page whose form needs the API. While the server of the site does not answer, the notice
     * saying so takes its place, so the reader learns it before they fill the form in and the form barely moves. The
     * live region is on the page before the notice, since a region added with its text is not read out everywhere.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import UnavailableNotice from "#lib/components/shortener/UnavailableNotice.svelte";

    let { text, unavailableText, focusId }: { text: string; unavailableText: string; focusId: string } = $props();
</script>

<div role="status">
    {#if access.isDown}
        <UnavailableNotice
            class="mt-3 max-w-reading border border-zinc-300 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-900"
            text={unavailableText}
            {focusId}
        />
    {/if}
</div>

{#if !access.isDown}
    <P class="mt-2 max-w-reading text-zinc-600 dark:text-zinc-400">{text}</P>
{/if}
