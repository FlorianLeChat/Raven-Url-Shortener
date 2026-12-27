<script lang="ts">
    /**
     * Confirmation of a reminder address, the page the confirmation email links to. The token travels in the fragment
     * of the address, which the browser never sends to a server, and is read once the page is in the browser: the
     * prerendered page holds none, so its button waits until then. Confirming is a click, never the opening of the
     * page, so a mail client previewing the link confirms nothing. The API answers a refused token in its own words,
     * and the way to the management page takes the place of the button, since the same token would be refused again; a
     * reader who hosts their own server is also told to connect the site to it, since only that server knows its
     * tokens. An address without a token is a dead end, drawn as the error page with the ways out, rather than a page
     * asking to confirm an address it does not hold. Once read, the token leaves the address bar and the history, so a
     * shared screen or a later visitor of the browser never finds it there; the page keeps it in memory until it is
     * closed. Another confirmation link opened in the same tab changes the fragment alone, so it is read again then.
     * The links to the management page reload the document once an analytics tracker started, so none runs there (see
     * AnalyticsScripts).
     *
     * @author Claude
     */
    import { resolve } from "$app/paths";
    import { goto } from "$app/navigation";
    import { tick, onMount } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { confirmReminder } from "#lib/api/reminder.js";
    import { restoreFocus } from "#lib/utils/browser.js";
    import { tracker } from "#lib/state/tracker.svelte.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";
    import RavenNotice from "#lib/components/ui/RavenNotice.svelte";

    /**
     * Shape of a confirmation token: 32 bytes in hexadecimal, as the API draws it.
     *
     * @author Claude
     */
    const TOKEN_PATTERN = /^[0-9a-f]{64}$/;

    const titleId = $props.id();
    const confirmId = `${ titleId }-confirm`;

    let token = $state<string | null>( null );
    let isRead = $state( false );
    let confirming = $state( false );
    let confirmed = $state( false );
    let isRefused = $state( false );
    let error = $state<string | null>( null );

    const isMissing = $derived( isRead && token === null );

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
        else if ( result.error === "network" )
        {
            error = m.common_error_network();
        }
        else
        {
            error = result.error.message;
            isRefused = result.error.code < 500 && result.error.code !== 429;
        }

        await tick();

        if ( confirmed || isRefused )
        {
            document.getElementById( titleId )?.focus();
        }
        else
        {
            await restoreFocus( confirmId );
        }
    };

    /**
     * Reads the token of the address, starts the page again with it, then takes it out of the address.
     *
     * @author Claude
     */
    const readToken = (): void =>
    {
        const fragment = window.location.hash.slice( 1 );

        token = TOKEN_PATTERN.test( fragment ) ? fragment : null;
        isRead = true;
        confirmed = false;
        isRefused = false;
        error = null;

        if ( fragment !== "" )
        {
            void goto( resolve( "/reminder" ), { state: {}, shallow: true, replace: true } );
        }
    };

    /**
     * Reads the token again when a new fragment came with another confirmation link.
     *
     * @author Claude
     */
    const readNewToken = (): void =>
    {
        if ( window.location.hash.length > 1 )
        {
            readToken();
        }
    };

    onMount( readToken );
</script>

<svelte:window onhashchange={readNewToken} />

{#snippet ways()}
    <Button class={GLOW_BUTTON} color="primary" size="lg" shadow href={resolve( "/" )}>
        {m.error_home()}
    </Button>

    <Button class="gap-2" color="alternative" size="lg" href={resolve( "/manage" )} data-sveltekit-reload={tracker.hasStarted}>
        <Icon name="key" />
        {m.reminder_manage()}
    </Button>
{/snippet}

{#snippet otherServer()}
    <P class="mt-4 max-w-[34rem] text-zinc-600 dark:text-zinc-400">
        {m.reminder_other_server()}
        <A class="font-medium text-primary-700 dark:text-primary-400" href={resolve( "/server" )}>{m.server_title()}</A>
    </P>
{/snippet}

{#snippet manage()}
    <Button class="mt-6 gap-2" color="alternative" href={resolve( "/manage" )} data-sveltekit-reload={tracker.hasStarted}>
        <Icon name="key" />
        {m.reminder_manage()}
    </Button>
{/snippet}

{#if isMissing}
    <RavenNotice keyword={m.error_keyword_generic()} title={m.reminder_missing_title()} actions={ways}>
        {m.reminder_missing()}
    </RavenNotice>
{:else}
    <PageTitle
        id={titleId}
        keyword={confirmed ? m.reminder_confirmed_keyword() : m.reminder_keyword()}
        tone="iris"
        title={confirmed ? m.reminder_confirmed_title() : m.reminder_title()}
        focusable
    />

    {#if confirmed}
        <P class="mt-6 flex max-w-[34rem] items-start gap-2 text-zinc-950 dark:text-zinc-100" role="status">
            <Icon name="check" class="mt-1 size-4 shrink-0 text-primary-700 dark:text-primary-400" />
            {m.reminder_confirmed()}
        </P>

        {@render manage()}
    {:else}
        <P class="mt-2 max-w-[34rem] text-zinc-600 dark:text-zinc-400">{m.reminder_lead()}</P>

        {#if error}
            <P class="mt-6 flex max-w-[34rem] items-start gap-2 text-red-700 dark:text-red-400" role="alert">
                <Icon name="error" class="mt-1 size-4 shrink-0" />
                {error}
            </P>
        {/if}

        {#if isRefused}
            {@render otherServer()}
            {@render manage()}
        {:else}
            <Button
                id={confirmId}
                class={`mt-6 gap-2 ${ GLOW_BUTTON }`}
                color="primary"
                shadow
                disabled={token === null || confirming}
                onclick={confirm}
            >
                {#if confirming}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name="mail" />
                {/if}

                {m.reminder_confirm()}
            </Button>
        {/if}
    {/if}
{/if}
