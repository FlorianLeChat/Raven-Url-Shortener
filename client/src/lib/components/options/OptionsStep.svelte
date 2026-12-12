<script lang="ts">
    /**
     * Second step: the raven's good practice banner, then the options shared by every address, one switchable section
     * per option of the API, beside the summary. The password carries the "Recommended" badge, the webhook and the MQTT
     * broker the "Advanced" one. The webhook and the MQTT broker need the link management, so their switches are
     * disabled without it. The link management holds the optional reminder address. Below the options, a hint says
     * how long a link lives when nothing ends it sooner.
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a labelled `<section>`.
     *
     * @author Claude
     */
    import { hostOf } from "#lib/utils/url.js";
    import MqttFields from "./MqttFields.svelte";
    import * as m from "#lib/locales/messages.js";
    import OptionsTips from "./OptionsTips.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import OptionSection from "./OptionSection.svelte";
    import WebhookFields from "./WebhookFields.svelte";
    import PasswordFields from "./PasswordFields.svelte";
    import OptionsSummary from "./OptionsSummary.svelte";
    import ReminderFields from "./ReminderFields.svelte";
    import { backToAddresses } from "#lib/utils/history.js";
    import ExpirationFields from "./ExpirationFields.svelte";
    import VisitLimitFields from "./VisitLimitFields.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";

    const options = $derived( shortener.options );
    const hosts = $derived( [ ...new Set( shortener.rows.map( ( row ) => hostOf( row.url ) ) ) ] );
</script>

<StepHeader
    step="options"
    keyword={m.options_keyword()}
    tone="iris"
    title={m.options_title()}
    lead={m.options_lead()}
/>

<div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <div>
        <OptionsTips />

        <section
            class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
            aria-label={m.options_region()}
        >
            <div class="flex flex-wrap items-center gap-1.5 border-b border-zinc-200 px-5 py-3 text-sm text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                <span>{m.options_targets()}</span>

                {#each hosts as host ( host )}
                    <span class="rounded-full bg-zinc-100 px-2.5 py-1 font-mono text-xs text-zinc-950 dark:bg-zinc-800 dark:text-zinc-50">{host}</span>
                {/each}

                <Button class="ms-auto" size="xs" color="alternative" onclick={backToAddresses}>
                    {m.options_edit_addresses()}
                </Button>
            </div>

            <OptionSection
                bind:checked={options.passwordEnabled}
                title={m.options_password_title()}
                description={m.options_password_description()}
                badge={m.options_badge_recommended()}
            >
                <PasswordFields />
            </OptionSection>

            <OptionSection
                bind:checked={options.expirationEnabled}
                title={m.options_expiration_title()}
                description={m.options_expiration_description()}
            >
                <ExpirationFields />
            </OptionSection>

            <OptionSection
                bind:checked={options.maxVisitsEnabled}
                title={m.options_max_visits_title()}
                description={m.options_max_visits_description()}
            >
                <VisitLimitFields />
            </OptionSection>

            <OptionSection
                bind:checked={options.apiManagement}
                title={m.options_api_title()}
                description={m.options_api_description()}
            >
                <ReminderFields />
            </OptionSection>

            <OptionSection
                bind:checked={options.webhookEnabled}
                title={m.options_webhook_title()}
                description={options.apiManagement ? m.options_webhook_description() : m.options_requires_api()}
                badge={m.options_badge_advanced()}
                badgeColor="gray"
                disabled={!options.apiManagement}
            >
                <WebhookFields />
            </OptionSection>

            <OptionSection
                bind:checked={options.mqttEnabled}
                title={m.options_mqtt_title()}
                description={options.apiManagement ? m.options_mqtt_description() : m.options_requires_api()}
                badge={m.options_badge_advanced()}
                badgeColor="gray"
                disabled={!options.apiManagement}
            >
                <MqttFields />
            </OptionSection>
        </section>

        <p class="mt-3.5 flex items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
            <Icon name="clock" class="mt-0.75 size-3.5 shrink-0" />
            {m.options_retention()}
        </p>
    </div>

    <OptionsSummary />
</div>
