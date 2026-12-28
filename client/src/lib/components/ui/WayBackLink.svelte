<script lang="ts">
    /**
     * Link above the title of a legal document or of the help page, back to the task the reader left to consult it
     * (see `wayBack`). It names that task, and nothing shows when there is none.
     *
     * @author Claude
     */
    import Icon from "./Icon.svelte";
    import A from "flowbite-svelte/A.svelte";
    import { wayBack } from "#lib/state/way-back.svelte.js";
</script>

{#if wayBack.link}
    <A
        class="mb-3 inline-flex min-h-11 items-center gap-1.5 text-sm font-medium text-primary-700 sm:min-h-6 dark:text-primary-400"
        href={wayBack.link.href}
    >
        <Icon name="back" />
        {wayBack.link.label}
    </A>
{/if}
