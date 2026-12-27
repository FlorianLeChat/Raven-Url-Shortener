<script lang="ts">
    /**
     * What the instance declares about the personal data (its hosting in Europe, the GDPR), which the home page and the
     * privacy policy repeat, and what the logs of the server hold of it. Declaring the GDPR gives every setting it holds
     * its protective value, in the other rows too (see `declareGdpr`), and locks them: a line
     * names those it changed, and unticking the box before a save gives them their former values back. Logs without masking hold the
     * whole IP addresses, so that box is then ticked and locked.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Helper from "flowbite-svelte/Helper.svelte";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import { declareGdpr, withdrawGdpr } from "#lib/utils/settings.js";
    import { LOG_MASKINGS, HELPER_TONE } from "#lib/config/settings.js";

    let {
        settings = $bindable(),
        disabled = false
    }: {
        settings: InstanceSettingsInput;
        disabled?: boolean;
    } = $props();

    const maskingName = $props.id();
    const lockedId = `${ maskingName }-locked`;

    const isGdpr = $derived( settings.privacy.gdpr );
    const isUnmasked = $derived( settings.privacy.logMasking === "none" );

    let undeclared = $state.raw<InstanceSettingsInput | null>( null );

    /**
     * Names of the settings the declaration changed, those the reader sees in this row left out.
     *
     * @author Claude
     */
    const changed = $derived.by( () =>
    {
        if ( undeclared === null || !isGdpr )
        {
            return [];
        }

        const { analytics, reports, trustRequests } = undeclared;

        return [
            analytics.respectDnt !== settings.analytics.respectDnt && m.settings_analytics_dnt(),
            reports.emailDays !== settings.reports.emailDays && m.settings_reports_email(),
            reports.retentionDays !== settings.reports.retentionDays && m.settings_reports_retention(),
            trustRequests.retentionDays !== settings.trustRequests.retentionDays && m.settings_trust_requests_retention()
        ].filter( ( name ) => name !== false );
    } );

    $effect( () =>
    {
        if ( disabled )
        {
            undeclared = null;
        }
    } );

    /**
     * Declares the GDPR, or takes the declaration back, with the values it had replaced until a save.
     *
     * @param isDeclared Whether the instance complies with the GDPR.
     * @author Claude
     */
    const setGdpr = ( isDeclared: boolean ): void =>
    {
        const current = $state.snapshot( settings );

        if ( isDeclared )
        {
            undeclared = current;
            settings = declareGdpr( current );

            return;
        }

        settings = undeclared === null
            ? { ...current, privacy: { ...current.privacy, gdpr: false } }
            : withdrawGdpr( current, undeclared );
        undeclared = null;
    };
</script>

<SettingCheckbox
    label={m.settings_privacy_europe()}
    help={m.settings_privacy_europe_help()}
    bind:checked={settings.privacy.hostedInEurope}
    {disabled}
/>

<SettingCheckbox
    label={m.settings_privacy_gdpr()}
    help={m.settings_privacy_gdpr_help()}
    bind:checked={() => isGdpr, setGdpr}
    {disabled}
/>

<div class="empty:absolute" role="status">
    {#if changed.length > 0}
        <P class="max-w-reading ps-6 text-sm text-zinc-950 dark:text-zinc-50">{m.settings_privacy_gdpr_changed( { settings: changed.join( ", " ) } )}</P>
    {/if}
</div>

<SettingCheckbox
    label={m.settings_privacy_ip()}
    help={m.settings_privacy_ip_help()}
    bind:checked={() => settings.privacy.fullIpAddresses || isUnmasked, ( isFull ) => ( settings.privacy.fullIpAddresses = isFull )}
    disabled={disabled || isGdpr || isUnmasked}
/>

<fieldset disabled={disabled || isGdpr} aria-describedby={isGdpr ? lockedId : undefined}>
    <legend class="mb-2 text-sm font-medium">{m.settings_privacy_masking()}</legend>

    <div class="grid gap-2 sm:grid-cols-3">
        {#each LOG_MASKINGS as masking ( masking.value )}
            <RadioCard
                bind:group={settings.privacy.logMasking}
                name={maskingName}
                value={masking.value}
                title={masking.title()}
                help={masking.help()}
            />
        {/each}
    </div>

    {#if isGdpr}
        <Helper class={[ "mt-1.5 max-w-reading", HELPER_TONE.help ]} id={lockedId}>{m.settings_privacy_locked()}</Helper>
    {/if}
</fieldset>
