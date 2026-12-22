<script lang="ts">
    /**
     * Service a webhook sends its messages to: the reader's own endpoint, or one of those the API knows the format of.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Label from "flowbite-svelte/Label.svelte";
    import Select from "flowbite-svelte/Select.svelte";
    import type { WebhookFormat } from "#lib/api/types.js";
    import { WEBHOOK_SERVICES } from "#lib/config/webhooks.js";

    let { value = $bindable(), disabled = false }: { value: WebhookFormat; disabled?: boolean } = $props();

    const fieldId = $props.id();
</script>

<div class="min-w-0">
    <Label class="mb-1.5" for={fieldId}>{m.webhook_service_label()}</Label>

    <Select
        id={fieldId}
        items={WEBHOOK_SERVICES.map( ( service ) => ( { value: service.value, name: service.label() } ) )}
        placeholder=""
        bind:value
        {disabled}
    />
</div>
