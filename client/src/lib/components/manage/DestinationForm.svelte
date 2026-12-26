<script lang="ts">
    /**
     * Form of the webhook or of the MQTT broker of a key, opened in place of its row (see KeySettings), with the fields
     * the shortener offers for a new link. It edits the draft kept by the session, so what is typed stays while the
     * reader goes to another tab. "Save" stays enabled: an address or a topic the API would refuse turns red, says what to
     * type and takes the focus. The server tests the destination before it saves it, so the button waits for its answer,
     * and a refusal shows above the buttons in its own words. The API never answers the credentials of a broker: left
     * empty, they are kept.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { updateDestination } from "#lib/api/manage.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import MqttFields from "#lib/components/options/MqttFields.svelte";
    import type { DestinationDraft } from "#lib/state/manager.svelte.js";
    import WebhookFields from "#lib/components/options/WebhookFields.svelte";
    import { findMqttProblem, findWebhookProblem } from "#lib/utils/destinations.js";

    let { draft = $bindable(), title, disabled, ondone, oncancel }: {
        draft: DestinationDraft;
        title: string;
        disabled: boolean;
        ondone: ( data: Link ) => void;
        oncancel: () => void;
    } = $props();

    const titleId = $props.id();

    let isChecked = $state( false );
    let saving = $state( false );
    let error = $state<string | null>( null );

    const webhookProblem = $derived( findWebhookProblem( draft.values.format, draft.values.url ) );
    const mqttProblem = $derived( findMqttProblem( draft.values.url, draft.values.topic ) );
    const problemField = $derived.by( () =>
    {
        if ( draft.kind === "webhook" )
        {
            return webhookProblem === null ? null : "webhook-url";
        }

        return mqttProblem === null ? null : `mqtt-${ mqttProblem }`;
    } );

    onMount( () =>
    {
        document.getElementById( titleId )?.focus();
    } );

    /**
     * Gathers the options of the destination the API reads. Empty credentials are left out, since the API would remove
     * the saved ones.
     *
     * @author Claude
     */
    const readOptions = () =>
    {
        const { url, topic, events, format, username, password } = draft.values;

        if ( draft.kind === "webhook" )
        {
            return { webhookUrl: url.trim(), webhookFormat: format, webhookEvents: events };
        }

        return {
            mqttUrl: url.trim(),
            mqttTopic: topic.trim(),
            mqttEvents: events,
            ...( username === "" ? {} : { mqttUsername: username } ),
            ...( password === "" ? {} : { mqttPassword: password } )
        };
    };

    /**
     * Saves the destination, or leads to the field that holds it back.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const save = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();
        isChecked = true;
        error = null;

        if ( problemField !== null )
        {
            await focusAfterUpdate( problemField );

            return;
        }

        saving = true;

        const result = await updateDestination( draft.linkId, manager.key, $state.snapshot( readOptions() ) );

        saving = false;

        if ( result.ok )
        {
            ondone( result.data );

            return;
        }

        error = result.error === "network" ? m.common_error_network() : result.error.message;
    };
</script>

<form class="grid gap-4 bg-zinc-50 px-4 py-4 dark:bg-zinc-950/60" aria-labelledby={titleId} novalidate onsubmit={save}>
    <Heading class="text-sm font-medium text-zinc-950 dark:text-zinc-50" tag="h3" id={titleId} tabindex={-1}>{title}</Heading>

    <fieldset class="grid min-w-0 gap-4" disabled={saving}>
        {#if draft.kind === "webhook"}
            <WebhookFields
                bind:format={draft.values.format}
                bind:url={draft.values.url}
                bind:events={draft.values.events}
                problem={webhookProblem}
                {isChecked}
            />
        {:else}
            <MqttFields
                bind:url={draft.values.url}
                bind:topic={draft.values.topic}
                bind:username={draft.values.username}
                bind:password={draft.values.password}
                bind:events={draft.values.events}
                problem={mqttProblem}
                keepsCredentials={!draft.isNew}
                {isChecked}
            />
        {/if}
    </fieldset>

    <div role="status">
        {#if error}
            <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                {error}
            </P>
        {/if}
    </div>

    <div class="flex flex-wrap justify-end gap-2 max-sm:flex-col">
        <Button color="alternative" disabled={saving} onclick={oncancel}>{m.common_cancel()}</Button>

        <Button class="gap-2" type="submit" color="primary" disabled={disabled || saving}>
            {#if saving}
                <Spinner class="me-1" size="4" color="gray" />
            {/if}

            {m.manage_setting_save()}
        </Button>
    </div>
</form>
