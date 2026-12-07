<script lang="ts">
    /**
     * Fields of the MQTT option: the broker, its topic, its credentials and the events it receives. Once the reader
     * typed a broker address that is not `mqtts://`, the field turns red, is marked invalid and says why under it.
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
    const isUrlInvalid = $derived( options.mqttProblem === "url" && options.mqttUrl !== "" );
</script>

<div class="grid gap-4 sm:grid-cols-2">
    <div>
        <Label class="mb-1.5" for="mqtt-url">{m.options_mqtt_url()}</Label>

        <Input
            id="mqtt-url"
            class="font-mono"
            color={isUrlInvalid ? "red" : "default"}
            bind:value={options.mqttUrl}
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

        <Input id="mqtt-topic" class="font-mono" bind:value={options.mqttTopic} />
    </div>

    <div>
        <Label class="mb-1.5" for="mqtt-username">{m.options_mqtt_username()}</Label>

        <Input id="mqtt-username" bind:value={options.mqttUsername} autocomplete="off" />
    </div>

    <div>
        <Label class="mb-1.5" for="mqtt-password">{m.options_mqtt_password()}</Label>

        <Input id="mqtt-password" type="password" bind:value={options.mqttPassword} autocomplete="new-password" />
    </div>
</div>

<EventChoices bind:selected={options.mqttEvents} />
