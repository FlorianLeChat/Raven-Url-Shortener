<script lang="ts">
    /**
     * Limits of the links over 24 hours: those a client and an IPv6 block create, those one site receives, and the
     * addresses the server checks for them. The last one, the addresses of one submission, only binds this website.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import NumberSetting from "./NumberSetting.svelte";
    import { SETTING_RANGES } from "#lib/config/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";

    let {
        value = $bindable(),
        errors,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "linkQuotas" ];
        errors: Record<string, string>;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <NumberSetting
        label={m.settings_quotas_client()}
        help={m.settings_quotas_client_help()}
        bind:value={value.perClient}
        range={SETTING_RANGES.quota}
        {errors}
        path="linkQuotas.perClient"
        {disabled}
    />

    <NumberSetting
        label={m.settings_quotas_block()}
        help={m.settings_quotas_block_help()}
        bind:value={value.perBlock}
        range={SETTING_RANGES.quota}
        {errors}
        path="linkQuotas.perBlock"
        {disabled}
    />

    <NumberSetting
        label={m.settings_quotas_client_site()}
        help={m.settings_quotas_client_site_help()}
        bind:value={value.perClientSite}
        range={SETTING_RANGES.quota}
        {errors}
        path="linkQuotas.perClientSite"
        {disabled}
    />

    <NumberSetting
        label={m.settings_quotas_site()}
        help={m.settings_quotas_site_help()}
        bind:value={value.perSite}
        range={SETTING_RANGES.quota}
        {errors}
        path="linkQuotas.perSite"
        {disabled}
    />

    <NumberSetting
        label={m.settings_quotas_checks()}
        help={m.settings_quotas_checks_help()}
        bind:value={value.checksPerClient}
        range={SETTING_RANGES.quota}
        {errors}
        path="linkQuotas.checksPerClient"
        {disabled}
    />

    <NumberSetting
        label={m.settings_quotas_checks_block()}
        help={m.settings_quotas_checks_block_help()}
        bind:value={value.checksPerBlock}
        range={SETTING_RANGES.quota}
        {errors}
        path="linkQuotas.checksPerBlock"
        {disabled}
    />

    <NumberSetting
        label={m.settings_quotas_batch()}
        help={m.settings_quotas_batch_help()}
        bind:value={value.batchSize}
        range={SETTING_RANGES.batchSize}
        {errors}
        path="linkQuotas.batchSize"
        {disabled}
    />
</div>
