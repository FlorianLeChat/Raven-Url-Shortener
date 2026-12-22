<script lang="ts">
    /**
     * Fields of the webhook option: the service that receives the events, its address, and the events it receives. Once
     * the reader typed an address the API would refuse, the field turns red, is marked invalid and says why under it.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import EventChoices from "./EventChoices.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { findWebhookService } from "#lib/config/webhooks.js";
    import WebhookServiceSelect from "./WebhookServiceSelect.svelte";

    const options = $derived( shortener.options );
    const service = $derived( findWebhookService( options.webhookFormat ) );
    const isInvalid = $derived( options.webhookProblem !== null && options.webhookUrl !== "" );

    const problem = $derived( options.webhookProblem === "service"
        ? m.options_webhook_mismatch( { service: service.label() } )
        : m.options_webhook_problem() );
</script>

<div class="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)]">
    <WebhookServiceSelect bind:value={options.webhookFormat} />

    <div class="min-w-0">
        <Label class="mb-1.5" for="webhook-url">{m.options_webhook_label()}</Label>

        <Input
            id="webhook-url"
            class="font-mono"
            type="url"
            color={isInvalid ? "red" : "default"}
            bind:value={options.webhookUrl}
            placeholder={service.placeholder}
            aria-invalid={isInvalid}
            aria-describedby={isInvalid ? "webhook-url-problem webhook-url-help" : "webhook-url-help"}
        />

        {#if isInvalid}
            <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="webhook-url-problem">{problem}</Helper>
        {/if}

        <Helper class="mt-1.5" id="webhook-url-help">
            {service.help()}
            {options.webhookFormat === "generic" ? m.options_webhook_help() : m.options_webhook_test_help()}
        </Helper>
    </div>
</div>

<EventChoices bind:selected={options.webhookEvents} />
