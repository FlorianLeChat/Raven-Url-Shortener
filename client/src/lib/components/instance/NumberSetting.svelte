<script lang="ts">
    /**
     * Number of the settings of the instance (see `SettingInput`), within the range the API accepts, which its helper
     * gives after what the number does. A number out of it, or none, is refused as the reader leaves the field, and the
     * form reads it before a save (see `getNumberProblems`), so the reader hears of it without asking the API. The
     * refusal goes as soon as the number fits. A number that fits but that another limit defeats gets a warning, which
     * stops no save (see `findLimitWarnings`).
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import SettingInput from "./SettingInput.svelte";
    import { formatNumber } from "#lib/utils/format.js";
    import { findFieldError } from "#lib/utils/settings.js";
    import { getNumberProblems } from "#lib/state/number-problems.js";
    import { getNumberWarnings } from "#lib/state/number-warnings.js";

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

    let hasLeft = $state( false );

    const problems = getNumberProblems();
    const readWarnings = getNumberWarnings();
    const refusal = $derived( findFieldError( errors, path ) );
    const limits = $derived( { min: formatNumber( range.min ), max: formatNumber( range.max ) } );
    const isAccepted = $derived( Number.isInteger( value ) && value >= range.min && value <= range.max );
    const problem = $derived( m.settings_range_problem( limits ) );
    const bounds = $derived( m.settings_range( limits ) );
    const warning = $derived( isAccepted ? readWarnings()[ path ] : undefined );

    const error = $derived.by( () =>
    {
        if ( isAccepted )
        {
            return refusal === problem ? undefined : refusal;
        }

        return hasLeft || refusal !== undefined ? problem : undefined;
    } );

    $effect( () =>
    {
        if ( !isAccepted )
        {
            problems.set( path, problem );
        }

        return () => problems.delete( path );
    } );
</script>

<SettingInput
    {label}
    type="number"
    bind:value
    min={range.min}
    max={range.max}
    help={help === undefined ? bounds : `${ help } ${ bounds }`}
    mono
    {error}
    {warning}
    {disabled}
    onblur={() => ( hasLeft = true )}
/>
