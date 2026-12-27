<script lang="ts">
    /**
     * Test of the mail server, under its fields: an address, the one of the account by default, and the button that has
     * the server write to it. The API sends the test through the saved settings, so the button waits while some changes
     * are not saved, and the line under the field says so. The outcome takes the place of that line, in the words of the
     * API when the mail server refused the email.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import { sendTestEmail } from "#lib/api/manage.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { HELPER_TONE } from "#lib/config/settings.js";
    import { manager } from "#lib/state/manager.svelte.js";

    let { account, disabled }: { account: string; disabled: boolean } = $props();

    const fieldId = $props.id();
    const helpId = `${ fieldId }-help`;

    let email = $derived( account );
    let running = $state( false );
    let outcome = $state<{ text: string; failed: boolean } | null>( null );

    const shown = $derived( disabled ? null : outcome );
    const help = $derived( disabled ? m.settings_test_unsaved() : "" );

    /**
     * Has the server write to the address, and tells whether the mail server took the email, or asks for an address
     * when none is typed.
     *
     * @author Claude
     */
    const send = async (): Promise<void> =>
    {
        if ( email.trim() === "" )
        {
            outcome = { text: m.settings_test_missing(), failed: true };
            document.getElementById( fieldId )?.focus();

            return;
        }

        running = true;
        outcome = null;

        const result = await sendTestEmail( manager.key, email.trim() );

        running = false;

        if ( result.ok )
        {
            outcome = { text: m.settings_test_done(), failed: false };
        }
        else
        {
            const text = result.error === "network"
                ? m.common_error_network()
                : result.error.errors?.email?.[ 0 ]?.message ?? result.error.message;

            outcome = { text, failed: true };
        }
    };
</script>

<div class="grid gap-x-3 gap-y-1.5 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end" role="group" aria-label={m.settings_test_title()}>
    <div class="min-w-0">
        <Label class="mb-1.5" for={fieldId}>{m.settings_test_email()}</Label>

        <Input
            id={fieldId}
            type="email"
            color={shown?.failed ? "red" : "default"}
            aria-invalid={shown?.failed ?? false}
            bind:value={email}
            autocomplete="email"
            aria-describedby={helpId}
        />
    </div>

    <Button class="gap-2 max-sm:order-last max-sm:mt-1.5" color="alternative" disabled={disabled || running} onclick={send}>
        {#if running}
            <Spinner class="me-1" size="4" color="gray" />
        {:else}
            <Icon name="mail" />
        {/if}

        {m.settings_test_send()}
    </Button>

    <Helper class={[ "max-w-reading sm:col-span-2", shown?.failed ? HELPER_TONE.error : HELPER_TONE.help, "empty:absolute" ]} id={helpId} role="status">
        {#if shown && !shown.failed}
            <span class="inline-flex items-center gap-1.5 text-zinc-950 dark:text-zinc-100">
                <Icon name="check" class="size-3.5 text-primary-700 dark:text-primary-400" />
                {shown.text}
            </span>
        {:else}
            {shown?.text ?? help}
        {/if}
    </Helper>
</div>
