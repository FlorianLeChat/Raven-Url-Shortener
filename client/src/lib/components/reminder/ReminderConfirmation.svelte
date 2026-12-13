<script lang="ts">
    /**
     * Confirmation of a reminder address, the page the confirmation email links to. The token travels in the fragment
     * of the address, which the browser never sends to a server, and is read once the page is in the browser: the
     * prerendered page holds none, so its button waits until then. Confirming is a click, never the opening of the
     * page, so a mail client previewing the link confirms nothing. The API answers a refused token in its own words.
     * An address without a token says so and offers the management page in place of a button that could never work.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { confirmReminder } from "#lib/api/reminder.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    /**
     * Shape of a confirmation token: 32 bytes in hexadecimal, as the API draws it.
     *
     * @author Claude
     */
    const TOKEN_PATTERN = /^[0-9a-f]{64}$/;

    let token = $state<string | null>( null );
    let isRead = $state( false );
    let confirming = $state( false );
    let confirmed = $state( false );
    let error = $state<string | null>( null );

    const isMissing = $derived( isRead && token === null );
    const problem = $derived( isMissing ? m.reminder_missing() : error );

    /**
     * Sends the token to the API.
     *
     * @author Claude
     */
    const confirm = async (): Promise<void> =>
    {
        if ( token === null )
        {
            return;
        }

        confirming = true;
        error = null;

        const result = await confirmReminder( token );

        confirming = false;

        if ( result.ok )
        {
            confirmed = true;
        }
        else
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };

    onMount( () =>
    {
        const fragment = window.location.hash.slice( 1 );

        token = TOKEN_PATTERN.test( fragment ) ? fragment : null;
        isRead = true;
    } );
</script>

<PageTitle keyword={m.reminder_keyword()} tone="iris" title={m.reminder_title()} />

<P class="mt-2 max-w-prose text-zinc-600 dark:text-zinc-400">{m.reminder_lead()}</P>

{#if confirmed}
    <P class="mt-6 flex max-w-xl items-start gap-2 text-zinc-950 dark:text-zinc-100" role="status">
        <Icon name="check" class="mt-1 size-4 shrink-0 text-primary-700 dark:text-primary-400" />
        {m.reminder_confirmed()}
    </P>

    <Button class="mt-6 gap-2" color="alternative" href={resolve( "/manage" )}>
        <Icon name="key" />
        {m.reminder_manage()}
    </Button>
{:else}
    {#if problem}
        <P class="mt-6 flex max-w-xl items-start gap-2 text-red-700 dark:text-red-400" role="alert">
            <Icon name="error" class="mt-1 size-4 shrink-0" />
            {problem}
        </P>
    {/if}

    {#if isMissing}
        <Button class="mt-6 gap-2" color="alternative" href={resolve( "/manage" )}>
            <Icon name="key" />
            {m.reminder_manage()}
        </Button>
    {:else}
        <Button class={`mt-6 gap-2 ${ GLOW_BUTTON }`} color="primary" shadow disabled={token === null || confirming} onclick={confirm}>
            {#if confirming}
                <Spinner class="me-1" size="4" color="gray" />
            {:else}
                <Icon name="mail" />
            {/if}

            {m.reminder_confirm()}
        </Button>
    {/if}
{/if}
