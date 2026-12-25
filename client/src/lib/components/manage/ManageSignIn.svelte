<script lang="ts">
    /**
     * Sign-in of the management page. The creator of a link names it, by its short link, its slug or its UUID, and
     * types its API key; the administrator types the administrator API key alone, then searches for the link. The
     * key is checked by the API before the page opens anything, and a refusal is shown with the words of the API
     * under the field it concerns. A link named in the address of the page, by a reload or a shared address, fills the
     * link field, and opens at once for the administrator once their key is accepted. A creator whose key expired
     * within its grace period is offered to replace it (see ExpiredKeyNotice) instead of the words of the API, which
     * name the rotation endpoint for API clients. A creator may ask this device to remember the link and its key,
     * after a warning that anyone using the device could then manage the link; the remembered links show above the
     * form and open in one click; one the address names, as the results of the shortener do, opens at once. With any
     * other link named there, the key is all that is left to type, so its field takes the focus. A short link that names another server is refused before its key leaves the browser.
     * The administrator API key is never remembered. While the button is disabled, what is missing is told to screen
     * readers only: the labelled fields already show it. Its frame is hand-written: the
     * Flowbite card always renders a `<div>`, and this one is a `<form>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import IssuedKeys from "./IssuedKeys.svelte";
    import * as m from "#lib/locales/messages.js";
    import { keyGrace } from "#lib/utils/limits.js";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import ManageHeader from "./ManageHeader.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import DeletedNotice from "./DeletedNotice.svelte";
    import Helper from "flowbite-svelte/Helper.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { isLinkIdentifier } from "../../../params.js";
    import { serverName } from "#lib/utils/api-server.js";
    import RememberedLinks from "./RememberedLinks.svelte";
    import ExpiredKeyNotice from "./ExpiredKeyNotice.svelte";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import RememberKey from "#lib/components/ui/RememberKey.svelte";
    import { addressedLink, recordManage } from "#lib/utils/history.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";
    import { readIdentifier, readOtherServer } from "#lib/utils/links.js";
    import { manager, type ManagerRole } from "#lib/state/manager.svelte.js";
    import { remembered, type RememberedLink } from "#lib/state/remembered.svelte.js";
    import { searchLinks, getManagedLink, type ManageResult } from "#lib/api/manage.js";

    const roles: { value: ManagerRole; title: () => string; help: () => string }[] = [
        { value: "owner", title: m.manage_role_owner, help: m.manage_role_owner_help },
        { value: "admin", title: m.manage_role_admin, help: m.manage_role_admin_help }
    ];

    let role = $state<ManagerRole>( "owner" );
    let link = $state( "" );
    let key = $state( "" );
    let shown = $state( false );
    let checking = $state( false );
    let rememberIt = $state( false );
    let errors = $state<{ link?: string; key?: string }>( {} );
    let expired = $state<{ identifier: string; key: string; deadline: string } | null>( null );

    let addressedIdentifier: string | null = null;

    const isOwner = $derived( role === "owner" );
    const lead = $derived( isOwner ? m.manage_lead() : m.manage_lead_admin() );
    const keyHelp = $derived( isOwner ? m.manage_key_help() : m.manage_admin_key_help() );
    const canSend = $derived( key.trim() !== "" && ( !isOwner || link.trim() !== "" ) && !checking );
    const needsInput = $derived( !canSend && !checking );

    /**
     * Shows a refusal of the API: a missing link under the link field, anything else under the key field.
     *
     * @param result Failed answer of the API.
     * @author Claude
     */
    const showRefusal = ( result: Exclude<ManageResult<unknown>, { ok: true }> ): void =>
    {
        if ( result.error === "network" )
        {
            errors = { key: m.common_error_network() };

            return;
        }

        errors = result.status === 404 ? { link: result.error.message } : { key: result.error.message };
    };

    /**
     * Opens for the administrator the link named in the address, above the search, so the back button returns to the
     * search. A link the API does not answer leaves the search alone.
     *
     * @param typedKey Administrator API key the API accepted.
     * @author Claude
     */
    const openAddressedLink = async ( typedKey: string ): Promise<void> =>
    {
        const identifier = addressedIdentifier;
        const result = identifier === null ? null : await getManagedLink( identifier, typedKey );

        if ( result?.ok )
        {
            manager.link = result.data;
            await recordManage( { query: "", state: "", page: 1, link: true }, result.data.slug );
        }
    };

    /**
     * Opens the link of a creator once the API accepts its key, and remembers it on this device when the creator
     * asked to.
     *
     * @param identifier Slug or UUID of the link.
     * @param typedKey API key of the link.
     * @author Claude
     */
    const openOwnLink = async ( identifier: string, typedKey: string ): Promise<void> =>
    {
        const result = await getManagedLink( identifier, typedKey );

        checking = false;

        if ( result.ok )
        {
            if ( rememberIt )
            {
                remembered.remember( result.data, typedKey );
            }

            manager.open( "owner", typedKey, result.data );
            await recordManage( { query: "", state: "", page: 1, link: true }, result.data.slug, true );
        }
        else if ( result.error !== "network" && result.rotationDeadline !== null )
        {
            expired = { identifier, key: typedKey, deadline: result.rotationDeadline };
        }
        else
        {
            showRefusal( result );
        }
    };

    /**
     * Opens a link remembered on this device with its stored key, its fields filled in so a refusal shows under them.
     *
     * @param entry Remembered link.
     * @author Claude
     */
    const openRemembered = async ( entry: RememberedLink ): Promise<void> =>
    {
        link = entry.slug;
        key = entry.key;
        rememberIt = true;
        checking = true;
        errors = {};
        expired = null;

        await openOwnLink( entry.slug, entry.key );
    };

    /**
     * Checks the key with the API, then opens the link of the creator or the search of the administrator.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const signIn = async ( event: SubmitEvent ): Promise<void> =>
    {
        event.preventDefault();

        const identifier = isOwner ? readIdentifier( link ) : "";
        const typedKey = key.trim();

        if ( !canSend )
        {
            return;
        }

        if ( identifier === null )
        {
            errors = { link: m.manage_link_invalid() };

            return;
        }

        const otherServer = isOwner ? readOtherServer( link ) : null;

        if ( otherServer !== null )
        {
            errors = { link: m.manage_link_other_server( { server: serverName( otherServer ) } ) };

            return;
        }

        checking = true;
        errors = {};
        expired = null;

        if ( isOwner )
        {
            await openOwnLink( identifier, typedKey );

            return;
        }

        const result = await searchLinks( typedKey, "", "", 1 );

        checking = false;

        if ( result.ok )
        {
            manager.open( "admin", typedKey, null );
            manager.results = result.data;
            await recordManage( { query: "", state: "", page: 1, link: false }, null, true );
            await openAddressedLink( typedKey );
        }
        else
        {
            showRefusal( result );
        }
    };

    onMount( () =>
    {
        remembered.sync();

        const named = addressedLink();

        addressedIdentifier = named !== null && isLinkIdentifier( named ) ? named : null;
        link = addressedIdentifier ?? "";

        const known = remembered.links.find( ( entry ) => entry.slug === addressedIdentifier || entry.id === addressedIdentifier );

        if ( known )
        {
            void openRemembered( known );
        }
        else if ( addressedIdentifier !== null )
        {
            document.getElementById( "manage-key" )?.focus();
        }
    } );
</script>

<ManageHeader keyword={m.manage_keyword()} title={m.manage_title()} {lead} />

{#if manager.deletedSlug}
    <div class="mt-6 max-w-xl">
        <DeletedNotice slug={manager.deletedSlug} />
    </div>
{/if}

<div class="max-w-xl">
    <IssuedKeys />
</div>

{#if isOwner && remembered.links.length > 0}
    <div class="mt-6 max-w-xl">
        <RememberedLinks busy={checking} onopen={openRemembered} />
    </div>
{/if}

<form
    class="mt-6 grid max-w-xl gap-5 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    onsubmit={signIn}
>
    <fieldset class="grid gap-3 sm:grid-cols-2">
        <legend class="mb-2 text-sm font-medium text-zinc-950 dark:text-zinc-50">{m.manage_role_legend()}</legend>

        {#each roles as choice ( choice.value )}
            <RadioCard bind:group={role} name="manage-role" value={choice.value} title={choice.title()} help={choice.help()} />
        {/each}
    </fieldset>

    {#if isOwner}
        <div>
            <Label class="mb-1.5" for="manage-link">{m.manage_link_label()}</Label>

            <Input
                id="manage-link"
                class="font-mono"
                color={errors.link ? "red" : "default"}
                placeholder={m.manage_link_placeholder()}
                bind:value={link}
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                aria-invalid={errors.link !== undefined}
                aria-describedby="manage-link-help"
            />

            <Helper class={[ "mt-1.5", errors.link && "text-red-700 dark:text-red-400" ]} id="manage-link-help" aria-live="polite">
                {errors.link ?? m.manage_link_help()}
            </Helper>
        </div>
    {/if}

    <div>
        <Label class="mb-1.5" for="manage-key">{isOwner ? m.manage_key_label() : m.manage_admin_key_label()}</Label>

        <Input
            id="manage-key"
            class="pe-10 font-mono"
            type={shown ? "text" : "password"}
            color={errors.key ? "red" : "default"}
            bind:value={key}
            autocomplete="current-password"
            spellcheck="false"
            aria-invalid={errors.key !== undefined}
            aria-describedby="manage-key-help"
        >
            {#snippet right()}
                <PasswordReveal bind:shown />
            {/snippet}
        </Input>

        <Helper class={[ "mt-1.5", errors.key && "text-red-700 dark:text-red-400" ]} id="manage-key-help" aria-live="polite">
            {errors.key ?? keyHelp}
        </Helper>
    </div>

    {#if isOwner}
        <RememberKey bind:checked={rememberIt} />
    {/if}

    <Button class={`gap-2 justify-self-end max-sm:justify-self-stretch ${ GLOW_BUTTON }`} type="submit" color="primary" shadow disabled={!canSend} aria-describedby={needsInput ? "manage-missing" : undefined}>
        {#if checking}
            <Spinner class="me-1" size="4" color="gray" />
        {:else}
            <Icon name="key" />
        {/if}

        {isOwner ? m.manage_submit_owner() : m.manage_submit_admin()}
    </Button>

    <P class="sr-only" id="manage-missing" role="status">
        {#if needsInput}{isOwner ? m.manage_missing_owner() : m.manage_missing_admin()}{/if}
    </P>
</form>

{#if isOwner}
    <P class="mt-4 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">{m.manage_key_lost( { grace: keyGrace() } )}</P>
{/if}

{#if expired && isOwner}
    <div class="mt-6 max-w-xl">
        <ExpiredKeyNotice identifier={expired.identifier} key={expired.key} deadline={expired.deadline} />
    </div>
{/if}
