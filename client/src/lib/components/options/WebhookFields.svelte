<script lang="ts">
    /**
     * Fields of the webhook option: the service that receives the events, its address, and the events it receives. Once
     * the reader typed an address the API would refuse, or left it empty in a form they submitted (`isChecked`), the
     * field turns red, is marked invalid and says why under it.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import EventChoices from "./EventChoices.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { findWebhookService } from "#lib/config/webhooks.js";
    import WebhookServiceSelect from "./WebhookServiceSelect.svelte";
    import type { LinkEvent, WebhookFormat } from "#lib/api/types.js";

    let {
        format = $bindable(),
        url = $bindable(),
        events = $bindable(),
        problem,
        isChecked = false
    }: {
        format: WebhookFormat;
        url: string;
        events: LinkEvent[];
        problem: "https" | "service" | null;
        isChecked?: boolean;
    } = $props();

    const service = $derived( findWebhookService( format ) );
    const isInvalid = $derived( problem !== null && ( isChecked || url !== "" ) );

    const reason = $derived( problem === "service"
        ? m.options_webhook_mismatch( { service: service.label() } )
        : m.options_webhook_problem() );
</script>

<div class="@container">
    <div class="grid grid-cols-[minmax(0,1fr)] gap-4 @md:grid-cols-[12rem_minmax(0,1fr)]">
        <WebhookServiceSelect bind:value={format} />

        <div class="min-w-0">
            <Label class="mb-1.5" for="webhook-url">{m.options_webhook_label()}</Label>

            <Input
                id="webhook-url"
                class="font-mono"
                type="url"
                color={isInvalid ? "red" : "default"}
                bind:value={url}
                placeholder={service.placeholder}
                autocomplete="off"
                aria-invalid={isInvalid}
                aria-describedby={isInvalid ? "webhook-url-problem webhook-url-help" : "webhook-url-help"}
            />

            {#if isInvalid}
                <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="webhook-url-problem">{reason}</Helper>
            {/if}

            <Helper class="mt-1.5 max-w-reading" id="webhook-url-help">
                {service.help()}
                {format === "generic" ? m.options_webhook_help() : m.options_webhook_test_help()}
            </Helper>
        </div>
    </div>
</div>

<EventChoices bind:selected={events} channel={m.options_webhook_title()} />
