<script lang="ts">
    /**
     * Second step: the options shared by every address, one switchable section
     * per option of the API, beside the summary. The link management comes first with the "Recommended" badge: it is
     * the only option that cannot be added once the links are created. The disclosure of the webhook and the MQTT
     * broker carries the "Advanced" one. The webhook and the MQTT broker, which only developers wire up, sit behind a
     * disclosure at the bottom of the card, closed unless one of them is on, so a reader who wants a plain link faces
     * four options. They need the link management, so their switches are disabled without it. The link management holds
     * the choice of the key and the optional reminder address. Links joining a key the reader holds follow its webhook
     * and its broker, so their switches are disabled then too, and say so. The options cannot change while the links
     * are being created. Below the options, a
     * hint says how long a link lives when nothing ends it sooner. The
     * expiration, the webhook and the MQTT broker are left out while the administrator has closed them on the instance,
     * unless the reader applied the administrator API key in the summary, and the disclosure goes with the last two
     * when both are closed. Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a
     * labelled `<section>`.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import KeyFields from "./KeyFields.svelte";
    import { hostOf } from "#lib/utils/url.js";
    import MqttFields from "./MqttFields.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import OptionSection from "./OptionSection.svelte";
    import WebhookFields from "./WebhookFields.svelte";
    import OptionsSummary from "./OptionsSummary.svelte";
    import PasswordFields from "./PasswordFields.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import ExpirationFields from "./ExpirationFields.svelte";
    import VisitLimitFields from "./VisitLimitFields.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import StepHeader from "#lib/components/shortener/StepHeader.svelte";
    import { keyValidity, unvisitedRetention } from "#lib/utils/limits.js";

    const options = $derived( shortener.options );
    const unvisited = $derived( unvisitedRetention() );
    const hosts = $derived( [ ...new Set( shortener.rows.map( ( row ) => hostOf( row.url ) ) ) ] );
    const advancedId = $props.id();

    /**
     * Line under the title of an option the management key carries: what it does, or why it is disabled.
     *
     * @param description What the option does.
     * @author Claude
     */
    const describeKeyOption = ( description: string ): string =>
    {
        if ( options.hasNewKey )
        {
            return description;
        }

        return options.apiManagement ? m.options_follows_key() : m.options_requires_api();
    };

    const hasAdvanced = $derived( access.canUseWebhooks || access.canUseMqtt );
</script>

<StepHeader
    step="options"
    keyword={m.options_keyword()}
    tone="iris"
    title={m.options_title()}
    lead={m.options_lead()}
/>

<div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <div class="flex flex-col">
        <section
            class={[
                "rounded-xl border border-zinc-200 bg-white shadow-xs transition-opacity duration-200 dark:border-zinc-800 dark:bg-zinc-900",
                shortener.submitting && "opacity-60"
            ]}
            aria-label={m.options_region()}
            inert={shortener.submitting}
        >
            <div class="flex flex-wrap items-center gap-1.5 border-b border-zinc-200 px-5 py-3 text-sm text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
                <span>{m.options_targets()}</span>

                {#each hosts as host ( host )}
                    <span class="max-w-full truncate rounded-full bg-zinc-100 px-2.5 py-1 font-mono text-xs text-zinc-950 dark:bg-zinc-800 dark:text-zinc-50">{host}</span>
                {/each}
            </div>

            <OptionSection
                bind:checked={options.apiManagement}
                title={m.options_api_title()}
                description={m.options_api_description()}
                details={options.joinsExistingKey ? undefined : m.options_api_details( { validity: keyValidity() } )}
                badge={m.options_badge_recommended()}
            >
                <KeyFields />
            </OptionSection>

            <OptionSection
                bind:checked={options.passwordEnabled}
                title={m.common_password()}
                description={m.options_password_description()}
                details={m.options_password_details( { attempts: access.limits.passwordFailures } )}
            >
                <PasswordFields />
            </OptionSection>

            {#if access.canUseExpiration}
                <OptionSection
                    bind:checked={options.expirationEnabled}
                    title={m.options_expiration_title()}
                    description={m.options_expiration_description()}
                    details={m.options_expiration_details()}
                >
                    <ExpirationFields />
                </OptionSection>
            {/if}

            <OptionSection
                bind:checked={options.maxVisitsEnabled}
                title={m.common_visit_limit()}
                description={m.options_max_visits_description()}
                details={m.options_max_visits_details()}
            >
                <VisitLimitFields />
            </OptionSection>

            {#if hasAdvanced}
                <Button
                    class="w-full justify-between gap-3 rounded-none rounded-b-xl border-0 px-5 py-3.5 text-start text-sm font-medium focus-within:ring-inset aria-expanded:rounded-b-none aria-expanded:border-b aria-expanded:border-zinc-200 dark:aria-expanded:border-zinc-800"
                    color="alternative"
                    aria-expanded={options.showsAdvanced}
                    aria-controls={advancedId}
                    onclick={() => ( options.showsAdvanced = !options.showsAdvanced )}
                >
                    <span class="flex min-w-0 flex-wrap items-center gap-2">
                        {m.options_advanced()}
                        <Badge color="purple" rounded>{m.options_badge_advanced()}</Badge>
                    </span>

                    <Icon name={options.showsAdvanced ? "chevronUp" : "chevronDown"} />
                </Button>

                <div id={advancedId} hidden={!options.showsAdvanced}>
                    {#if access.canUseWebhooks}
                        <OptionSection
                            bind:checked={options.webhookEnabled}
                            title={m.options_webhook_title()}
                            description={describeKeyOption( m.options_webhook_description() )}
                            details={options.webhookFormat === "generic"
                                ? m.options_webhook_details()
                                : m.options_webhook_service_details()}
                            disabled={!options.hasNewKey}
                        >
                            <WebhookFields
                                bind:format={options.webhookFormat}
                                bind:url={options.webhookUrl}
                                bind:events={options.webhookEvents}
                                problem={options.webhookProblem}
                                isChecked={shortener.pressedEarly}
                            />
                        </OptionSection>
                    {/if}

                    {#if access.canUseMqtt}
                        <OptionSection
                            bind:checked={options.mqttEnabled}
                            title={m.options_mqtt_title()}
                            description={describeKeyOption( m.options_mqtt_description() )}
                            details={m.options_mqtt_details()}
                            disabled={!options.hasNewKey}
                        >
                            <MqttFields
                                bind:url={options.mqttUrl}
                                bind:topic={options.mqttTopic}
                                bind:username={options.mqttUsername}
                                bind:password={options.mqttPassword}
                                bind:events={options.mqttEvents}
                                problem={options.mqttProblem}
                                isChecked={shortener.pressedEarly}
                            />
                        </OptionSection>
                    {/if}
                </div>
            {/if}
        </section>

        <P class="mt-3.5 flex max-w-reading items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
            <Icon name="clock" class="mt-0.75 size-3.5 shrink-0" />
            {unvisited === null ? m.options_retention_unlimited() : m.options_retention( { delay: unvisited } )}
        </P>
    </div>

    <OptionsSummary />
</div>
