<script lang="ts" module>
    /**
     * Identifier of the origin the reader pastes in the settings of a private API, in the notes under the form: the
     * errors it can explain lead there.
     *
     * @author Claude
     */
    export const ORIGIN_ID = "server-origin";
</script>

<script lang="ts">
    /**
     * Choice of the server: the address of the API the reader hosts, checked before the site switches to it, since a
     * wrong one would leave every page without an answer. Once connected, a band above the field names the server and
     * its state, with the way back to the server of the site, and the main button leads on: to the setup of an instance
     * that has none yet, or to the shortener. It turns back into "Connect this site" as soon as the address changes.
     *
     * Switching loads the page again (see `server`), which clears the options of the shortener, so the form says it
     * when one is on there, and drops the focus: the band then takes it, so the outcome is read out, the return to the
     * server of the site included. A choice the browser refuses to keep is no fault of the address, so it is said
     * apart. The link to the setup page reloads the document, so no analytics tracker runs there (see
     * AnalyticsScripts). Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a
     * `<form>`.
     *
     * @author Claude
     */
    import { resolve } from "$app/paths";
    import { tick, onMount } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import { server } from "#lib/state/api-server.svelte.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import { checkServer, type ServerProblem } from "#lib/api/instance.js";
    import { serverName, readServerAddress, type ServerAddressProblem } from "#lib/utils/api-server.js";

    const FIELD_ID = "server-address";
    const HELP_ID = `${ FIELD_ID }-help`;

    const messages: Record<ServerProblem | ServerAddressProblem | "missing", () => string> = {
        missing: m.server_error_missing,
        invalid: m.server_error_invalid,
        insecure: m.server_error_insecure,
        unreachable: m.server_error_unreachable,
        private: m.server_error_private,
        unknown: m.server_error_unknown
    };

    let address = $state( "" );
    let checking = $state( false );
    let isSwitched = $state( false );
    let isStorageRefused = $state( false );
    let band = $state<HTMLElement>();
    let problem = $state<keyof typeof messages | null>( null );

    const typed = $derived( readServerAddress( address ) );
    const isConnected = $derived( server.chosen !== null );
    const isUnchanged = $derived( isConnected && typed.ok && typed.url === server.chosen );
    const isWaiting = $derived( access.initialized === null && !access.unavailable );
    const canSwitch = $derived( isConnected || address.trim() !== "" );
    const isOriginInDoubt = $derived( problem === "unreachable" || problem === "private" );
    const losesOptions = $derived( canSwitch && shortener.hasOptions );

    /**
     * Shows why the address is refused, and brings the reader back to it.
     *
     * @param reason Reason of the refusal.
     * @author Claude
     */
    const refuse = ( reason: keyof typeof messages ): void =>
    {
        problem = reason;
        document.getElementById( FIELD_ID )?.focus();
    };

    /**
     * Keeps a choice, which loads the page again, or says the browser refuses to.
     *
     * @param choice Address of the server, or `null` for the server of the site.
     * @author Claude
     */
    const choose = ( choice: string | null ): void =>
    {
        isStorageRefused = !server.choose( choice );
    };

    /**
     * Checks the typed address, then switches to its server.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const connect = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        if ( checking || isUnchanged )
        {
            return;
        }

        problem = null;

        if ( address.trim() === "" )
        {
            refuse( "missing" );

            return;
        }

        if ( !typed.ok )
        {
            refuse( typed.error );

            return;
        }

        checking = true;

        const { url } = typed;
        const failure = await checkServer( url );

        checking = false;

        if ( failure === null )
        {
            choose( url );
        }
        else
        {
            refuse( failure );
        }
    };

    onMount( () =>
    {
        server.sync();

        address = server.chosen === null ? "" : serverName( server.chosen );
        isSwitched = server.takeSwitch();

        if ( isSwitched )
        {
            void tick().then( () => band?.focus() );
        }
    } );
</script>

<form
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    onsubmit={connect}
>
    {#if isConnected || isSwitched}
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
            <div class="min-w-0 text-sm" role="status" tabindex="-1" bind:this={band}>
                {#if !isConnected}
                    <P class="flex items-start gap-2 text-sm font-medium text-zinc-950 dark:text-zinc-50">
                        <Icon name="check" class="mt-0.5 size-4 text-primary-700 dark:text-primary-400" />
                        {m.server_returned()}
                    </P>
                {:else if access.unavailable}
                    <P class="flex items-start gap-2 text-sm font-medium wrap-anywhere text-red-700 dark:text-red-400">
                        <Icon name="error" class="mt-0.5 size-4" />
                        {m.server_unavailable( { server: server.name } )}
                    </P>
                {:else if isWaiting}
                    <P class="flex items-start gap-2 text-sm wrap-anywhere text-zinc-600 dark:text-zinc-400">
                        <Spinner class="mt-0.5" size="4" color="gray" />
                        {m.server_checking( { server: server.name } )}
                    </P>
                {:else}
                    <P class="flex items-start gap-2 text-sm font-medium wrap-anywhere text-zinc-950 dark:text-zinc-50">
                        <Icon name="check" class="mt-0.5 size-4 text-primary-700 dark:text-primary-400" />
                        {m.server_connected( { server: server.name } )}
                    </P>

                    <P class="ps-6 text-sm text-zinc-600 tabular-nums dark:text-zinc-400">
                        {access.initialized ? m.footer_version( { version: access.version } ) : m.server_not_set_up()}
                    </P>
                {/if}
            </div>

            <div class="flex flex-wrap gap-2">
                {#if access.unavailable}
                    <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={() => void access.load()}>
                        {m.common_retry()}
                    </Button>
                {/if}

                {#if isConnected}
                    <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={() => choose( null )}>
                        {m.server_reset()}
                    </Button>
                {/if}
            </div>
        </div>
    {/if}

    <div class="grid gap-1.5 p-4">
        <Label for={FIELD_ID}>{m.server_address_label()}</Label>

        <Input
            id={FIELD_ID}
            class="font-mono max-sm:px-2"
            color={problem ? "red" : "default"}
            bind:value={address}
            inputmode="url"
            placeholder="https://api.example.org"
            autocomplete="off"
            spellcheck={false}
            autocapitalize="none"
            aria-invalid={problem !== null}
            aria-describedby={HELP_ID}
        />

        <Helper class={[ problem && "text-red-700 dark:text-red-400" ]} id={HELP_ID} aria-live="polite">
            {problem ? messages[ problem ]() : m.server_address_help()}
        </Helper>

        {#if isOriginInDoubt}
            <A class="inline-flex min-h-11 items-center justify-self-start text-sm font-medium text-primary-700 sm:min-h-6 dark:text-primary-400" href={`#${ ORIGIN_ID }`}>
                {m.server_error_help()}
            </A>
        {/if}

        {#if isStorageRefused}
            <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                <Icon name="error" class="mt-0.5 size-3.5" />
                {m.server_error_storage()}
            </P>
        {/if}

        {#if losesOptions}
            <P class="flex items-start gap-1.5 text-sm text-amber-900 dark:text-amber-200">
                <Icon name="alert" class="mt-0.5 size-3.5" />
                {m.server_change_clears()}
            </P>
        {/if}
    </div>

    <div class="flex justify-end border-t border-zinc-200 px-4 py-3 max-sm:flex-col dark:border-zinc-800">
        {#if isUnchanged && access.initialized === false}
            <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow href={resolve( "/setup" )} data-sveltekit-reload>
                {m.server_set_up()}
                <Icon name="forward" />
            </Button>
        {:else if isUnchanged && access.initialized}
            <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow href={resolve( "/shorten" )}>
                {m.header_shorten()}
                <Icon name="forward" />
            </Button>
        {:else}
            <Button class={`gap-2 ${ GLOW_BUTTON }`} type="submit" color="primary" shadow disabled={checking || isUnchanged}>
                {#if checking}
                    <Spinner class="me-1" size="4" color="gray" />
                    {m.server_connecting()}
                {:else}
                    <Icon name="server" />
                    {m.server_connect()}
                {/if}
            </Button>
        {/if}
    </div>
</form>
