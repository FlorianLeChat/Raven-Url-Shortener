<script lang="ts">
    /**
     * Fields of the expiration option: quick durations and the date, in the reader's time zone.
     *
     * The browser draws the date field in its own language and format, which no attribute changes, so the chosen date
     * is also spelled out under the field in the language of the site, and the field is described by it. An empty date
     * turns red once the reader tried to create the links.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { formatLocalDateTime } from "#lib/utils/format.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { describeExpirationRange } from "#lib/utils/expiration.js";
    import DurationPresets from "#lib/components/ui/DurationPresets.svelte";

    const options = $derived( shortener.options );

    const isInvalid = $derived( options.expirationProblem === "range"
        || ( shortener.pressedEarly && options.expirationProblem === "missing" ) );

    const reading = $derived( options.expiresAt === "" ? null : formatLocalDateTime( options.expiresAt, "full" ) );
</script>

<DurationPresets longest={access.expirationDays} value={options.expiresAt} onpick={( days ) => options.setExpirationIn( days )} />

<div>
    <Label class="mb-1.5" for="expires-at">{m.options_expiration_label()}</Label>

    <Input
        id="expires-at"
        class="max-w-xs font-mono"
        type="datetime-local"
        min={options.expirationMin}
        max={options.expirationMax}
        color={isInvalid ? "red" : "default"}
        bind:value={options.expiresAt}
        aria-invalid={isInvalid}
        aria-describedby={reading ? "expires-at-reading expires-at-help" : "expires-at-help"}
    />

    {#if reading}
        <P class="mt-1.5 text-sm text-zinc-950 dark:text-zinc-100" id="expires-at-reading">
            {m.options_expiration_reading( { date: reading } )}
        </P>
    {/if}

    <Helper class={[ "mt-1.5 max-w-reading", isInvalid && "text-red-700 dark:text-red-400" ]} id="expires-at-help">
        {describeExpirationRange( access.expirationDays )}
    </Helper>
</div>
