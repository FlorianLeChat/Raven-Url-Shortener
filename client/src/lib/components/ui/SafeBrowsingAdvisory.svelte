<script lang="ts">
    /**
     * Credit Google asks for beside every warning that comes from Safe Browsing, with the page that explains it. `contestable`
     * adds that Google can be wrong and where the owner of the site says so, for a reader whose address was refused.
     *
     * @author Claude
     */
    import NewTabMark from "./NewTabMark.svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import { SAFE_BROWSING_MISTAKE_URL, SAFE_BROWSING_ADVISORY_URL } from "#lib/config/safe-browsing.js";

    let { contestable = false }: { contestable?: boolean } = $props();
</script>

<P class="mt-1 text-sm">
    <A class="gap-1 py-0.5 text-primary-700 dark:text-primary-400 max-sm:min-h-11" href={SAFE_BROWSING_ADVISORY_URL} target="_blank" rel="external noopener noreferrer">
        {m.common_safe_browsing_advisory()}
        <NewTabMark />
    </A>
</P>

{#if contestable}
    <P class="mt-1 max-w-reading text-sm text-zinc-700 dark:text-zinc-300">
        {m.common_safe_browsing_mistake()}

        <A class="gap-1 py-0.5 text-primary-700 dark:text-primary-400 max-sm:min-h-11" href={SAFE_BROWSING_MISTAKE_URL} target="_blank" rel="external noopener noreferrer">
            {m.common_safe_browsing_contest()}
            <NewTabMark />
        </A>
    </P>
{/if}
