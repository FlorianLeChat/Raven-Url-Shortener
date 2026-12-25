<script lang="ts">
    /**
     * Number of the settings of the instance (see `SettingInput`), within the range the API accepts, which its helper
     * gives after what the number does.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SettingInput from "./SettingInput.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import { findFieldError } from "#lib/utils/settings.js";

    let {
        label,
        help,
        value = $bindable(),
        range,
        errors,
        path,
        disabled = false
    }: {
        label: string;
        help?: string;
        value: number;
        range: { min: number; max: number };
        errors: Record<string, string>;
        path: string;
        disabled?: boolean;
    } = $props();

    const bounds = $derived( m.settings_range( { min: formatNumber( range.min ), max: formatNumber( range.max ) } ) );
</script>

<SettingInput
    {label}
    type="number"
    bind:value
    min={range.min}
    max={range.max}
    help={help === undefined ? bounds : `${ help } ${ bounds }`}
    mono
    error={findFieldError( errors, path )}
    {disabled}
/>
