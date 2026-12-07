<script lang="ts">
    /**
     * Fields of the webhook option: the HTTPS address that receives the events, and the events it receives. Once the
     * reader typed an address that is not HTTPS, the field turns red, is marked invalid and says why under it.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import EventChoices from "./EventChoices.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";

    const options = $derived( shortener.options );
    const isInvalid = $derived( options.webhookProblem !== null && options.webhookUrl !== "" );
</script>

<div>
    <Label class="mb-1.5" for="webhook-url">{m.options_webhook_label()}</Label>

    <Input
        id="webhook-url"
        class="font-mono"
        type="url"
        color={isInvalid ? "red" : "default"}
        bind:value={options.webhookUrl}
        placeholder="https://"
        aria-invalid={isInvalid}
        aria-describedby={isInvalid ? "webhook-url-problem webhook-url-help" : "webhook-url-help"}
    />

    {#if isInvalid}
        <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="webhook-url-problem">
            {m.options_webhook_problem()}
        </Helper>
    {/if}

    <Helper class="mt-1.5" id="webhook-url-help">{m.options_webhook_help()}</Helper>
</div>

<EventChoices bind:selected={options.webhookEvents} />
