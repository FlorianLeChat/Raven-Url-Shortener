<script lang="ts">
    /**
     * Quick durations of an expiration date, from a day to a year, without those past the longest life the reader may
     * give a link: a segmented control, which Flowbite lacks, so its
     * buttons are hand-written. The field beside it shows the date picked.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { EXPIRATION_PRESETS } from "#lib/config/shortener.js";

    let { longest, disabled = false, onpick }: {
        longest: number;
        disabled?: boolean;
        onpick: ( days: number ) => void;
    } = $props();

    const presets = $derived( EXPIRATION_PRESETS.filter( ( { days } ) => days <= longest ) );
</script>

<div
    class="inline-flex flex-wrap gap-0.5 justify-self-start rounded-lg bg-zinc-100 p-1 max-sm:grid max-sm:grid-cols-3 dark:bg-zinc-800"
    role="group"
    aria-label={m.options_expiration_presets()}
>
    {#each presets as preset ( preset.days )}
        <button
            class="rounded-md px-3 py-3 text-sm font-medium text-zinc-600 enabled:hover:text-zinc-950 disabled:cursor-not-allowed disabled:opacity-50 sm:py-1.5 dark:text-zinc-400 dark:enabled:hover:text-zinc-50"
            type="button"
            {disabled}
            onclick={() => onpick( preset.days )}
        >
            {preset.label()}
        </button>
    {/each}
</div>
