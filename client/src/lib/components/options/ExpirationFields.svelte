<script lang="ts">
    /**
     * Fields of the expiration option: quick durations and the date, in the reader's time zone.
     *
     * The presets are a segmented control, which Flowbite lacks, so they are hand-written buttons. The browser draws
     * the date field in its own language and format, which no attribute changes, so the chosen date is also spelled
     * out under the field in the language of the site, and the field is described by it.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { formatLocalDateTime } from "#lib/utils/format.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { EXPIRATION_PRESETS } from "#lib/config/shortener.js";

    const options = $derived( shortener.options );
    const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    const reading = $derived( options.expiresAt === "" ? null : formatLocalDateTime( options.expiresAt, "full" ) );
</script>

<div
        class="inline-flex flex-wrap gap-0.5 justify-self-start rounded-lg bg-zinc-100 p-1 max-sm:grid max-sm:grid-cols-3 dark:bg-zinc-800"
        role="group"
        aria-label={m.options_expiration_presets()}
>
    {#each EXPIRATION_PRESETS as preset ( preset.days )}
        <button
            class="rounded-md px-3 py-2.5 text-sm font-medium sm:py-1.5 text-zinc-600 hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-zinc-50"
            type="button"
            onclick={() => options.setExpirationIn( preset.days )}
        >
            {preset.label()}
        </button>
    {/each}
</div>

<div>
    <Label class="mb-1.5" for="expires-at">{m.options_expiration_label()}</Label>

    <Input
        id="expires-at"
        class="max-w-xs font-mono"
        type="datetime-local"
        min={options.expirationMin}
        max={options.expirationMax}
        color={options.expirationProblem === "range" ? "red" : "default"}
        bind:value={options.expiresAt}
        aria-invalid={options.expirationProblem === "range"}
        aria-describedby={reading ? "expires-at-reading expires-at-help" : "expires-at-help"}
    />

    {#if reading}
        <P class="mt-1.5 text-sm text-zinc-950 dark:text-zinc-100" id="expires-at-reading">
            {m.options_expiration_reading( { date: reading } )}
        </P>
    {/if}

    <Helper class={[ "mt-1.5", options.expirationProblem === "range" && "text-red-700 dark:text-red-400" ]} id="expires-at-help">
        {m.options_expiration_help( { timeZone } )}
    </Helper>
</div>
