<script lang="ts">
    /**
     * Fields of the MQTT option: the broker, its topic, its credentials and the events it receives. Once the reader
     * typed a broker address that is not `mqtts://`, the field turns red, is marked invalid and says why under it, as
     * do an empty address and an empty topic in a form they submitted (`isChecked`). A line under the
     * credentials says they are optional or, with `keepsCredentials`, that empty ones keep those saved.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import EventChoices from "./EventChoices.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import type { LinkEvent } from "#lib/api/types.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";

    let {
        url = $bindable(),
        topic = $bindable(),
        username = $bindable(),
        password = $bindable(),
        events = $bindable(),
        problem,
        isChecked = false,
        keepsCredentials = false
    }: {
        url: string;
        topic: string;
        username: string;
        password: string;
        events: LinkEvent[];
        problem: "url" | "topic" | null;
        isChecked?: boolean;
        keepsCredentials?: boolean;
    } = $props();

    const isUrlInvalid = $derived( problem === "url" && ( isChecked || url !== "" ) );
    const isTopicInvalid = $derived( isChecked && topic.trim() === "" );

    let shown = $state( false );
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <Label class="mb-1.5" for="mqtt-url">{m.options_mqtt_url()}</Label>

        <Input
            id="mqtt-url"
            class="font-mono"
            color={isUrlInvalid ? "red" : "default"}
            bind:value={url}
            placeholder="mqtts://"
            aria-invalid={isUrlInvalid}
            aria-describedby={isUrlInvalid ? "mqtt-url-problem" : undefined}
        />

        {#if isUrlInvalid}
            <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="mqtt-url-problem">
                {m.options_mqtt_problem()}
            </Helper>
        {/if}
    </div>

    <div>
        <Label class="mb-1.5" for="mqtt-topic">{m.options_mqtt_topic()}</Label>

        <Input
            id="mqtt-topic"
            class="font-mono"
            color={isTopicInvalid ? "red" : "default"}
            bind:value={topic}
            aria-invalid={isTopicInvalid}
            aria-describedby="mqtt-topic-help"
        />

        <Helper class={[ "mt-1.5", isTopicInvalid && "text-red-700 dark:text-red-400" ]} id="mqtt-topic-help">
            {isTopicInvalid ? m.options_mqtt_topic_missing() : m.options_mqtt_topic_help()}
        </Helper>
    </div>

    <div>
        <Label class="mb-1.5" for="mqtt-username">{m.options_mqtt_username()}</Label>

        <Input id="mqtt-username" bind:value={username} autocomplete="off" aria-describedby={keepsCredentials ? "mqtt-credentials-help" : undefined} />
    </div>

    <div>
        <Label class="mb-1.5" for="mqtt-password">{m.options_mqtt_password()}</Label>

        <Input
            id="mqtt-password"
            class="pe-10"
            type={shown ? "text" : "password"}
            bind:value={password}
            autocomplete="new-password"
            aria-describedby={keepsCredentials ? "mqtt-credentials-help" : undefined}
        >
            {#snippet right()}
                <PasswordReveal bind:shown field={m.options_mqtt_password()} />
            {/snippet}
        </Input>
    </div>

    {#if keepsCredentials}
        <Helper class="max-w-reading sm:col-span-2" id="mqtt-credentials-help">{m.manage_destination_credentials()}</Helper>
    {/if}
</div>

<EventChoices bind:selected={events} channel={m.options_mqtt_title()} />
