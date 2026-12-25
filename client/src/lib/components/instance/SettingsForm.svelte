<script lang="ts">
    /**
     * Card of the settings of the instance, shared by the setup page and the Settings tab of the administrator. Its
     * rows come in five sections, each under a tinted band: the site (its address, its legal facts, the analytics), its
     * protection (the anti-robot check, Google Safe Browsing, the check of the target addresses, the trusted domains,
     * the private API, the rate limits, the link passwords, the limits of the links), the links and their keys (the
     * slugs, the reserved words, the expiry dates, the destinations, the management keys, the unvisited links, the
     * statistics), the reports and the trust requests, and the mail and notifications of the operator (the mail server,
     * the webhook, the MQTT broker). A row that can be off has its switch, and its fields once on.
     * The card edits the settings it is bound to and saves nothing: the parent sends them from the footer it renders,
     * which needs no hairline: every row closes on one. An index above the card leads to each section, and the parent
     * may add a test under the fields of the mail server (`mailTest`) and the release of a slug under the rules of the
     * slugs (`slugRelease`). The card takes the name of the visible title the parent gives (`labelledby`), or
     * holds one of its own for screen readers alone.
     *
     * A refusal of the API turns the field it names red; it moves the focus to the first of them, and the line above
     * the footer says to fix them; any other shows there. Its frame is hand-written: the Flowbite card always renders a
     * `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import { tick, type Snippet } from "svelte";
    import LinesInput from "./LinesInput.svelte";
    import SmtpFields from "./SmtpFields.svelte";
    import LegalFields from "./LegalFields.svelte";
    import * as m from "#lib/locales/messages.js";
    import ReportFields from "./ReportFields.svelte";
    import SettingInput from "./SettingInput.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import NumberSetting from "./NumberSetting.svelte";
    import SettingsIndex from "./SettingsIndex.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import AnalyticsFields from "./AnalyticsFields.svelte";
    import LinkQuotaFields from "./LinkQuotaFields.svelte";
    import RateLimitFields from "./RateLimitFields.svelte";
    import SettingCheckbox from "./SettingCheckbox.svelte";
    import CustomSlugFields from "./CustomSlugFields.svelte";
    import PrivateApiFields from "./PrivateApiFields.svelte";
    import StatisticsFields from "./StatisticsFields.svelte";
    import TargetCheckFields from "./TargetCheckFields.svelte";
    import LinkPasswordFields from "./LinkPasswordFields.svelte";
    import OperatorMqttFields from "./OperatorMqttFields.svelte";
    import SafeBrowsingFields from "./SafeBrowsingFields.svelte";
    import ManagementKeyFields from "./ManagementKeyFields.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import UnvisitedLinkFields from "./UnvisitedLinkFields.svelte";
    import OperatorWebhookFields from "./OperatorWebhookFields.svelte";
    import OptionSection from "#lib/components/options/OptionSection.svelte";
    import { findFieldError, type SettingsSecrets } from "#lib/utils/settings.js";
    import { RATE_LIMIT_MAX, SETTING_RANGES, SETTINGS_SECTIONS } from "#lib/config/settings.js";

    let {
        settings = $bindable(),
        secrets,
        errors,
        error,
        disabled = false,
        labelledby,
        mailTest,
        slugRelease,
        footer
    }: {
        settings: InstanceSettingsInput;
        secrets: SettingsSecrets;
        errors: Record<string, string>;
        error: string | null;
        disabled?: boolean;
        labelledby?: string;
        mailTest?: Snippet;
        slugRelease?: Snippet;
        footer: Snippet;
    } = $props();

    const titleId = $props.id();

    let card = $state<HTMLElement | null>( null );
    let marksField = $state( false );

    $effect( () =>
    {
        const hasRefusedField = Object.keys( errors ).length > 0;

        void tick().then( () =>
        {
            const field = hasRefusedField ? card?.querySelector<HTMLElement>( "[aria-invalid=true]" ) : null;

            marksField = Boolean( field );
            field?.focus();
        } );
    } );
</script>

{#snippet section( { id, title }: { id: string; title: () => string } )}
    <Heading
        class="border-b border-zinc-200 bg-zinc-50 px-5 py-2.5 text-sm font-semibold text-zinc-950 first-of-type:rounded-t-xl dark:border-zinc-800 dark:bg-zinc-950/60 dark:text-zinc-50"
        tag="h3"
        {id}
        tabindex={-1}
    >
        {title()}
    </Heading>
{/snippet}

{#snippet plainRow( title: string, description: string, content: Snippet )}
    <div class="border-b border-zinc-200 px-5 py-4.5 dark:border-zinc-800">
        <Heading class="font-medium text-base text-inherit dark:text-inherit" tag="h4">{title}</Heading>

        <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{description}</P>

        <div class="mt-4 grid gap-4">
            {@render content()}
        </div>
    </div>
{/snippet}

{#snippet website()}
    <SettingInput
        label={m.settings_website_url()}
        type="url"
        bind:value={settings.frontendUrl}
        placeholder="https://"
        mono
        error={findFieldError( errors, "frontendUrl" )}
        {disabled}
    />
{/snippet}

{#snippet legal()}
    <LegalFields bind:value={settings.legal} {errors} {disabled} />
{/snippet}

{#snippet reservedSlugs()}
    <LinesInput
        label={m.settings_slugs_reserved()}
        bind:value={settings.reservedSlugs}
        rows={5}
        help={m.settings_slugs_reserved_help()}
        error={findFieldError( errors, "reservedSlugs" )}
        {disabled}
    />
{/snippet}

{#snippet trustRequests()}
    <div class="grid gap-4 sm:grid-cols-2">
        <NumberSetting
            label={m.settings_trust_requests_delay()}
            help={m.settings_trust_requests_delay_help()}
            bind:value={settings.trustRequests.delayDays}
            range={SETTING_RANGES.trustDelay}
            {errors}
            path="trustRequests.delayDays"
            {disabled}
        />

        <NumberSetting
            label={m.settings_trust_requests_retention()}
            help={m.settings_trust_requests_retention_help()}
            bind:value={settings.trustRequests.retentionDays}
            range={SETTING_RANGES.archiveDays}
            {errors}
            path="trustRequests.retentionDays"
            {disabled}
        />
    </div>
{/snippet}

{#snippet expiration()}
    <div class="sm:max-w-80">
        <NumberSetting
            label={m.settings_expiration_days()}
            help={m.settings_expiration_days_help()}
            bind:value={settings.expirationDays}
            range={SETTING_RANGES.expirationDays}
            {errors}
            path="expirationDays"
            {disabled}
        />
    </div>
{/snippet}

{#snippet destinationLimit()}
    <div class="sm:max-w-56">
        <SettingInput
            label={m.settings_rate_limits_webhook()}
            type="number"
            bind:value={settings.rateLimits.webhook}
            min={0}
            max={RATE_LIMIT_MAX}
            help={m.settings_rate_limits_webhook_help()}
            mono
            error={findFieldError( errors, "rateLimits.webhook" )}
            {disabled}
        />
    </div>

    <SettingCheckbox
        label={m.settings_destinations_tls_ports()}
        help={m.settings_destinations_tls_ports_help()}
        bind:checked={settings.mqttTlsPortsOnly}
        {disabled}
    />
{/snippet}

{#snippet trustedDomains()}
    <LinesInput
        label={m.settings_trusted_domains_list()}
        bind:value={settings.trustedDomains}
        rows={5}
        help={m.settings_trusted_domains_help()}
        error={findFieldError( errors, "trustedDomains" )}
        placeholder="example.org"
        {disabled}
    />
{/snippet}

{#snippet passwords()}
    <LinkPasswordFields bind:value={settings.rateLimits} {errors} {disabled} />
{/snippet}

{#snippet linkQuotas()}
    <LinkQuotaFields bind:value={settings.linkQuotas} {errors} {disabled} />
{/snippet}

{#snippet slugs()}
    <div class="grid gap-4 sm:grid-cols-2">
        <NumberSetting
            label={m.settings_random_slugs_length()}
            help={m.settings_random_slugs_length_help()}
            bind:value={settings.randomSlugLength}
            range={SETTING_RANGES.randomSlugLength}
            {errors}
            path="randomSlugLength"
            {disabled}
        />
    </div>

    <CustomSlugFields bind:value={settings.customSlugs} {errors} {disabled} />

    {@render slugRelease?.()}
{/snippet}

{#snippet managementKeys()}
    <div class="sm:max-w-56">
        <NumberSetting
            label={m.settings_keys_limit()}
            bind:value={settings.maxLinksPerKey}
            range={SETTING_RANGES.linksPerKey}
            {errors}
            path="maxLinksPerKey"
            {disabled}
        />
    </div>

    <ManagementKeyFields bind:value={settings.managementKeys} {errors} {disabled} />
{/snippet}

{#snippet reports()}
    <ReportFields bind:value={settings.reports} {errors} {disabled} />
{/snippet}

{#snippet statistics()}
    <StatisticsFields bind:value={settings.statistics} {errors} {disabled} />
{/snippet}

<SettingsIndex />

<section
    bind:this={card}
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={labelledby ?? titleId}
>
    {#if labelledby === undefined}
        <Heading class="sr-only" tag="h2" id={titleId}>{m.settings_title()}</Heading>
    {/if}

    {@render section( SETTINGS_SECTIONS.site )}

    {@render plainRow( m.settings_website(), m.settings_website_description(), website )}

    {@render plainRow( m.settings_legal(), m.settings_legal_description(), legal )}

    <OptionSection
        title={m.settings_analytics()}
        description={m.settings_analytics_description()}
        level="h4"
        bind:checked={settings.analytics.enabled}
    >
        <AnalyticsFields bind:value={settings.analytics} {errors} {disabled} />
    </OptionSection>

    {@render section( SETTINGS_SECTIONS.protection )}

    <OptionSection
        title={m.settings_captcha()}
        description={m.settings_captcha_description()}
        level="h4"
        bind:checked={settings.captcha.enabled}
    />

    <OptionSection
        title={m.settings_safe_browsing()}
        description={m.settings_safe_browsing_description()}
        details={m.settings_safe_browsing_details()}
        level="h4"
        bind:checked={settings.safeBrowsing.enabled}
    >
        <SafeBrowsingFields bind:value={settings.safeBrowsing} {errors} hasKey={secrets.safeBrowsingKey} {disabled} />
    </OptionSection>

    <OptionSection
        title={m.settings_target_check()}
        description={m.settings_target_check_description()}
        level="h4"
        bind:checked={settings.targetCheck.enabled}
    >
        <TargetCheckFields bind:value={settings.targetCheck} {errors} {disabled} />
    </OptionSection>

    {@render plainRow( m.settings_trusted_domains(), m.settings_trusted_domains_description(), trustedDomains )}

    <OptionSection
        title={m.settings_private_api()}
        description={m.settings_private_api_description()}
        level="h4"
        bind:checked={settings.privateApi.enabled}
    >
        <PrivateApiFields bind:value={settings.privateApi} {errors} hasKey={secrets.privateApiKey} {disabled} />
    </OptionSection>

    <OptionSection
        title={m.settings_rate_limits()}
        description={m.settings_rate_limits_description()}
        level="h4"
        bind:checked={settings.rateLimits.enabled}
    >
        <RateLimitFields bind:value={settings.rateLimits} {errors} {disabled} />
    </OptionSection>

    {@render plainRow( m.settings_passwords(), m.settings_passwords_description(), passwords )}

    {@render plainRow( m.settings_quotas(), m.settings_quotas_description(), linkQuotas )}

    {@render section( SETTINGS_SECTIONS.links )}

    {@render plainRow( m.settings_custom_slugs(), m.settings_custom_slugs_description(), slugs )}

    {@render plainRow( m.settings_slugs(), m.settings_slugs_description(), reservedSlugs )}

    {@render plainRow( m.settings_expiration(), m.settings_expiration_description(), expiration )}

    {@render plainRow( m.settings_destinations(), m.settings_destinations_description(), destinationLimit )}

    {@render plainRow( m.settings_keys(), m.settings_keys_description(), managementKeys )}

    <OptionSection
        title={m.settings_unvisited()}
        description={m.settings_unvisited_description()}
        level="h4"
        bind:checked={settings.unvisitedLinks.enabled}
    >
        <UnvisitedLinkFields bind:value={settings.unvisitedLinks} {errors} {disabled} />
    </OptionSection>

    {@render plainRow( m.settings_statistics(), m.settings_statistics_description(), statistics )}

    {@render section( SETTINGS_SECTIONS.reports )}

    {@render plainRow( m.settings_reports(), m.settings_reports_description(), reports )}

    {@render plainRow( m.settings_trust_requests(), m.settings_trust_requests_description(), trustRequests )}

    {@render section( SETTINGS_SECTIONS.notifications )}

    <OptionSection
        title={m.settings_smtp()}
        description={m.settings_smtp_description()}
        level="h4"
        bind:checked={settings.smtp.enabled}
    >
        <SmtpFields bind:value={settings.smtp} {errors} hasPassword={secrets.smtpPassword} {disabled} />

        {@render mailTest?.()}
    </OptionSection>

    <OptionSection
        title={m.settings_webhook()}
        description={m.settings_webhook_description()}
        level="h4"
        bind:checked={settings.operatorWebhook.enabled}
    >
        <OperatorWebhookFields
            bind:value={settings.operatorWebhook}
            {errors}
            hasSecret={secrets.webhookSecret}
            {disabled}
        />
    </OptionSection>

    <OptionSection
        title={m.settings_mqtt()}
        description={m.settings_mqtt_description()}
        level="h4"
        bind:checked={settings.operatorMqtt.enabled}
    >
        <OperatorMqttFields bind:value={settings.operatorMqtt} {errors} hasPassword={secrets.mqttPassword} {disabled} />
    </OptionSection>

    <div role="status">
        {#if error}
            <P class="flex items-start gap-1.5 px-5 pt-3 text-sm text-red-700 dark:text-red-400">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {marksField ? m.settings_fields_invalid() : error}
            </P>
        {/if}
    </div>

    {@render footer()}
</section>
