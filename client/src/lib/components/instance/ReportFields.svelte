<script lang="ts">
    /**
     * Rules of the reports: how many pending ones close a link, how many a visitor may send, how long they are kept
     * once reviewed, a shorter time under the GDPR, and what happens to a reported link until the review.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import NumberSetting from "./NumberSetting.svelte";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import { limitRange } from "#lib/utils/settings.js";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import { GDPR_RETENTION, SETTING_RANGES } from "#lib/config/settings.js";

    let {
        value = $bindable(),
        errors,
        isGdpr,
        disabled = false
    }: {
        value: InstanceSettingsInput[ "reports" ];
        errors: Record<string, string>;
        isGdpr: boolean;
        disabled?: boolean;
    } = $props();
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <NumberSetting
        label={m.settings_reports_locking()}
        help={m.settings_reports_locking_help()}
        bind:value={value.lockingReports}
        range={SETTING_RANGES.reports}
        {errors}
        path="reports.lockingReports"
        {disabled}
    />

    <NumberSetting
        label={m.settings_reports_trusted()}
        help={m.settings_reports_trusted_help()}
        bind:value={value.trustedMax}
        range={SETTING_RANGES.reports}
        {errors}
        path="reports.trustedMax"
        {disabled}
    />

    <NumberSetting
        label={m.settings_reports_client()}
        help={m.settings_reports_client_help()}
        bind:value={value.perClientDaily}
        range={SETTING_RANGES.reports}
        {errors}
        path="reports.perClientDaily"
        {disabled}
    />

    <NumberSetting
        label={m.settings_reports_delay()}
        help={m.settings_reports_delay_help()}
        bind:value={value.clientDays}
        range={SETTING_RANGES.reportDays}
        {errors}
        path="reports.clientDays"
        {disabled}
    />

    <NumberSetting
        label={m.settings_reports_retention()}
        help={m.settings_reports_retention_help()}
        bind:value={value.retentionDays}
        range={limitRange( SETTING_RANGES.archiveDays, GDPR_RETENTION.archive, isGdpr )}
        {errors}
        path="reports.retentionDays"
        {disabled}
    />

    <NumberSetting
        label={m.settings_reports_email()}
        help={m.settings_reports_email_help()}
        bind:value={value.emailDays}
        range={limitRange( SETTING_RANGES.reportDays, GDPR_RETENTION.email, isGdpr )}
        {errors}
        path="reports.emailDays"
        {disabled}
    />
</div>

<SettingCheckbox
    label={m.settings_reports_freeze()}
    help={m.settings_reports_freeze_help()}
    bind:checked={value.freezeLinks}
    {disabled}
/>

<SettingCheckbox
    label={m.settings_reports_threat()}
    help={m.settings_reports_threat_help()}
    bind:checked={value.lockOnThreat}
    {disabled}
/>
