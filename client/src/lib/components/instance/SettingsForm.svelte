<script lang="ts">
    /**
     * Card of the settings of the instance, shared by the setup page and the Settings tab of the administrator: the
     * address of the website, then one row a group (the anti-robot check, Google Safe Browsing, the private API, the rate limits of the
     * API, the limit of the destinations of the links and the ports of their brokers, the links of one management
     * key, the mail server, the webhook and the MQTT broker of the operator, the analytics), each with its switch and
     * its fields once on. It edits the settings it is bound to and saves nothing: the parent sends them from the
     * footer it renders, which needs no hairline: every row closes on one. An index above the card leads to each group,
     * and the parent may add a test under the fields of the mail server (`mailTest`). A refusal of the API turns the field it
     * names red; it moves the focus to the first of them, and the line above the footer says to fix them; any other shows
     * there. Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled
     * `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import { tick, type Snippet } from "svelte";
    import SmtpFields from "./SmtpFields.svelte";
    import * as m from "#lib/locales/messages.js";
    import SettingInput from "./SettingInput.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import SettingsIndex from "./SettingsIndex.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import AnalyticsFields from "./AnalyticsFields.svelte";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import RateLimitFields from "./RateLimitFields.svelte";
    import PrivateApiFields from "./PrivateApiFields.svelte";
    import OperatorMqttFields from "./OperatorMqttFields.svelte";
    import SafeBrowsingFields from "./SafeBrowsingFields.svelte";
    import type { InstanceSettingsInput } from "#lib/api/types.js";
    import OperatorWebhookFields from "./OperatorWebhookFields.svelte";
    import OptionSection from "#lib/components/options/OptionSection.svelte";
    import { findFieldError, type SettingsSecrets } from "#lib/utils/settings.js";
    import { KEY_LINKS_MAX, RATE_LIMIT_MAX, HELPER_TONE } from "#lib/config/settings.js";

    let {
        settings = $bindable(),
        secrets,
        errors,
        error,
        disabled = false,
        mailTest,
        footer
    }: {
        settings: InstanceSettingsInput;
        secrets: SettingsSecrets;
        errors: Record<string, string>;
        error: string | null;
        disabled?: boolean;
        mailTest?: Snippet;
        footer: Snippet;
    } = $props();

    const titleId = $props.id();
    const portsHelpId = `${ titleId }-ports`;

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

{#snippet plainRow( id: string, title: string, description: string, content: Snippet )}
    <div class="border-b border-zinc-200 px-5 py-4.5 dark:border-zinc-800">
        <Heading class="font-medium text-base text-inherit dark:text-inherit" tag="h3" {id} tabindex={-1}>{title}</Heading>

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

    <div>
        <Checkbox
            class="shrink-0"
            classes={{ div: "min-h-6 font-normal" }}
            bind:checked={settings.mqttTlsPortsOnly}
            aria-describedby={portsHelpId}
            {disabled}
        >
            {m.settings_destinations_tls_ports()}
        </Checkbox>

        <Helper class={[ "mt-1.5", HELPER_TONE.help ]} id={portsHelpId}>
            {m.settings_destinations_tls_ports_help()}
        </Helper>
    </div>
{/snippet}

{#snippet keyLimit()}
    <div class="sm:max-w-56">
        <SettingInput
            label={m.settings_keys_limit()}
            type="number"
            bind:value={settings.maxLinksPerKey}
            min={1}
            max={KEY_LINKS_MAX}
            help={m.settings_keys_limit_help()}
            mono
            error={findFieldError( errors, "maxLinksPerKey" )}
            {disabled}
        />
    </div>
{/snippet}

<SettingsIndex />

<section
    bind:this={card}
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <Heading class="sr-only" tag="h2" id={titleId}>{m.settings_title()}</Heading>

    {@render plainRow( "settings-website", m.settings_website(), m.settings_website_description(), website )}

    <OptionSection
        id="settings-captcha"
        title={m.settings_captcha()}
        description={m.settings_captcha_description()}
        level="h3"
        bind:checked={settings.captcha.enabled}
    />

    <OptionSection
        id="settings-safe-browsing"
        title={m.settings_safe_browsing()}
        description={m.settings_safe_browsing_description()}
        level="h3"
        bind:checked={settings.safeBrowsing.enabled}
    >
        <SafeBrowsingFields bind:value={settings.safeBrowsing} {errors} hasKey={secrets.safeBrowsingKey} {disabled} />
    </OptionSection>

    <OptionSection
        id="settings-private-api"
        title={m.settings_private_api()}
        description={m.settings_private_api_description()}
        level="h3"
        bind:checked={settings.privateApi.enabled}
    >
        <PrivateApiFields bind:value={settings.privateApi} {errors} hasKey={secrets.privateApiKey} {disabled} />
    </OptionSection>

    <OptionSection
        id="settings-rate-limits"
        title={m.settings_rate_limits()}
        description={m.settings_rate_limits_description()}
        level="h3"
        bind:checked={settings.rateLimits.enabled}
    >
        <RateLimitFields bind:value={settings.rateLimits} {errors} {disabled} />
    </OptionSection>

    {@render plainRow( "settings-destinations", m.settings_destinations(), m.settings_destinations_description(), destinationLimit )}

    {@render plainRow( "settings-keys", m.settings_keys(), m.settings_keys_description(), keyLimit )}

    <OptionSection
        id="settings-smtp"
        title={m.settings_smtp()}
        description={m.settings_smtp_description()}
        level="h3"
        bind:checked={settings.smtp.enabled}
    >
        <SmtpFields bind:value={settings.smtp} {errors} hasPassword={secrets.smtpPassword} {disabled} />

        {@render mailTest?.()}
    </OptionSection>

    <OptionSection
        id="settings-webhook"
        title={m.settings_webhook()}
        description={m.settings_webhook_description()}
        level="h3"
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
        id="settings-mqtt"
        title={m.settings_mqtt()}
        description={m.settings_mqtt_description()}
        level="h3"
        bind:checked={settings.operatorMqtt.enabled}
    >
        <OperatorMqttFields bind:value={settings.operatorMqtt} {errors} hasPassword={secrets.mqttPassword} {disabled} />
    </OptionSection>

    <OptionSection
        id="settings-analytics"
        title={m.settings_analytics()}
        description={m.settings_analytics_description()}
        level="h3"
        bind:checked={settings.analytics.enabled}
    >
        <AnalyticsFields bind:value={settings.analytics} {errors} {disabled} />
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
