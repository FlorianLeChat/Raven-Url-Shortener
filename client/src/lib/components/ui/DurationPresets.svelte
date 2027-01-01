<script lang="ts">
    /**
     * Quick durations of an expiration date, from a day to a year, without those past the longest life the reader may
     * give a link: a segmented control, which Flowbite lacks, so its
     * buttons are hand-written. The preset that gives the date of the field reads as pressed, until the reader types
     * another date.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import { expirationIn } from "#lib/utils/expiration.js";
    import { EXPIRATION_PRESETS } from "#lib/config/shortener.js";

    let { longest, value, disabled = false, onpick }: {
        longest: number;
        value: string;
        disabled?: boolean;
        onpick: ( days: number ) => void;
    } = $props();

    const presets = $derived( EXPIRATION_PRESETS.filter( ( { days } ) => days <= longest ) );
</script>

<div
    class="inline-flex flex-wrap gap-0.5 justify-self-start rounded-lg max-sm:justify-self-stretch bg-zinc-100 p-1 max-sm:flex max-sm:[&>button]:grow dark:bg-zinc-800"
    role="group"
    aria-label={m.options_expiration_presets()}
>
    {#each presets as preset ( preset.days )}
        {const isPicked = $derived( value !== "" && value === expirationIn( preset.days, longest ) );}
        <button
            class={[
                "rounded-md px-3 py-3 text-sm font-medium whitespace-nowrap transition-colors duration-150 max-sm:min-w-11 max-sm:px-1 sm:py-1.5",
                "enabled:hover:text-zinc-950 disabled:cursor-not-allowed disabled:opacity-50 dark:enabled:hover:text-zinc-50",
                isPicked
                    ? "bg-white text-zinc-950 ring-1 ring-field-border dark:bg-zinc-900 dark:text-zinc-50"
                    : "text-zinc-600 dark:text-zinc-400"
            ]}
            type="button"
            data-segment
            aria-pressed={isPicked}
            {disabled}
            onclick={() => onpick( preset.days )}
        >
            {preset.label()}
        </button>
    {/each}
</div>
