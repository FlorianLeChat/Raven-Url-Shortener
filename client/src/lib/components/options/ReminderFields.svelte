<script lang="ts">
    /**
     * Field of the link management option: the optional address reminded a week and a day before the API keys expire.
     * The API sends it one confirmation email for the links shortened together and erases it unless it is confirmed
     * within 7 days. Once the reader typed an address without a local part or a domain, the field turns red, is marked
     * invalid and says why.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { REMINDER_EMAIL_MAX_LENGTH } from "#lib/config/shortener.js";

    const options = $derived( shortener.options );
    const isInvalid = $derived( options.reminderProblem !== null );
</script>

<div>
    <Label class="mb-1.5" for="reminder-email">{m.options_reminder_label()}</Label>

    <Input
        id="reminder-email"
        type="email"
        color={isInvalid ? "red" : "default"}
        maxlength={REMINDER_EMAIL_MAX_LENGTH}
        autocomplete="email"
        bind:value={options.reminderEmail}
        aria-invalid={isInvalid}
        aria-describedby={isInvalid ? "reminder-email-problem reminder-email-help" : "reminder-email-help"}
    />

    {#if isInvalid}
        <Helper class="mt-1.5 text-red-700 dark:text-red-400" id="reminder-email-problem">
            {m.options_reminder_problem()}
        </Helper>
    {/if}

    <Helper class="mt-1.5 max-w-reading" id="reminder-email-help">{m.options_reminder_help()}</Helper>
</div>
