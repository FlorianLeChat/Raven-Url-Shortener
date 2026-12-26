<script lang="ts">
    /**
     * Country whose law governs the terms of use, named in the reader's language and sorted by that name. The first
     * choice leaves it out, as on a new instance.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Select from "flowbite-svelte/Select.svelte";
    import { getLocale } from "#lib/locales/runtime.js";
    import { formatCountry } from "#lib/utils/format.js";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import { COUNTRY_CODES } from "#lib/config/countries.js";

    let {
        value = $bindable(),
        error,
        disabled = false
    }: {
        value: string;
        error?: string;
        disabled?: boolean;
    } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    const countries = $derived( COUNTRY_CODES
        .map( ( code ) => ( { value: code, name: formatCountry( code ) } ) )
        .toSorted( ( first, second ) => first.name.localeCompare( second.name, getLocale() ) ) );
</script>

<div class="min-w-0">
    <Label class="mb-1.5" for={fieldId}>{m.settings_legal_country()}</Label>

    <Select
        id={fieldId}
        items={[ { value: "", name: m.settings_legal_country_none() }, ...countries ]}
        placeholder=""
        bind:value
        {disabled}
        aria-invalid={error !== undefined}
        aria-describedby={error === undefined ? undefined : helpId}
    />

    {#if error !== undefined}
        <Helper class={[ "mt-1.5 max-w-reading", HELPER_TONE.error ]} id={helpId}>{error}</Helper>
    {/if}
</div>
