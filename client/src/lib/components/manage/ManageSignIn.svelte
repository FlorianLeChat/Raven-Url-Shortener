<script lang="ts">
    /**
     * Sign-in of the management page. The creator of a link names it, by its short link, its slug or its UUID, and
     * types its API key; the administrator types the administrator API key alone, then searches for the link. The key
     * is checked by the API before the page opens anything, and a refusal is shown with the words of the API under the
     * field it concerns. A link named in the address of the page, by a reload or a shared address, fills the link
     * field, and opens at once for the administrator once their key is accepted. A creator whose key expired within its
     * grace period is offered to replace it (see ExpiredKeyNotice) instead of the words of the API, which name the
     * rotation endpoint for API clients. A creator may ask this device to remember the link and its key, after a
     * warning that anyone using the device could then manage the link; the remembered links show above the form and
     * open in one click; one the address names, as the results of the shortener do, opens at once. With any other link
     * named there, the key is all that is left to type, so its field takes the focus. A short link that names another
     * server is refused before its key leaves the browser. The administrator API key is never remembered. Sent with an
     * empty field, the form says under it what to type and focuses the first one. A server that does not answer says
     * nothing of the key, so that failure shows above the button and leaves the fields alone; one that did not answer
     * when the page opened has its notice in place of the lead. A note beside the form, under it on a narrow screen,
     * leads a reader without their key to the help. Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<form>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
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
    import { requestKey } from "#lib/utils/key-handover.js";
    import ExpiredKeyNotice from "./ExpiredKeyNotice.svelte";
    import PageLead from "#lib/components/ui/PageLead.svelte";
    import SideNote from "#lib/components/ui/SideNote.svelte";
    import RadioCard from "#lib/components/ui/RadioCard.svelte";
    import RememberKey from "#lib/components/ui/RememberKey.svelte";
    import { restoreFocus, focusAfterUpdate } from "#lib/utils/browser.js";
    import PasswordReveal from "#lib/components/ui/PasswordReveal.svelte";
    import { readIdentifier, readOtherServer } from "#lib/utils/links.js";
    import { manager, type ManagerRole } from "#lib/state/manager.svelte.js";
    import { addressedLink, FIRST_ENTRY, recordManage } from "#lib/utils/history.js";
    import { remembered, type RememberedLink } from "#lib/state/remembered.svelte.js";
    import { searchLinks, getManagedLink, type ManageResult } from "#lib/api/manage.js";

    const roles: { value: ManagerRole; title: () => string; help: () => string }[] = [
        { value: "owner", title: m.manage_role_owner, help: m.manage_role_owner_help },
        { value: "admin", title: m.manage_role_admin, help: m.manage_role_admin_help }
    ];

    const submitId = $props.id();

    let role = $state<ManagerRole>( "owner" );
    let link = $state( "" );
    let key = $state( "" );
    let shown = $state( false );
    let checking = $state( false );
    let rememberIt = $state( false );
    let isUnreachable = $state( false );
    let errors = $state<{ link?: string; key?: string }>( {} );
    let expired = $state<{ identifier: string; key: string; deadline: string } | null>( null );

    let addressedIdentifier: string | null = null;

    const isOwner = $derived( role === "owner" );
    const lead = $derived( isOwner ? m.manage_lead() : m.manage_lead_admin() );
    const keyHelp = $derived( isOwner ? m.manage_key_help() : m.manage_admin_key_help() );

    /**
     * Shows a refusal of the API: a missing link under the link field, any other refusal under the key field, which
     * takes the focus, and a server that did not answer above the button.
     *
     * @param result Failed answer of the API.
     * @author Claude
     */
    const showRefusal = ( result: Exclude<ManageResult<unknown>, { ok: true }> ): void =>
    {
        if ( result.error === "network" )
        {
            isUnreachable = true;
            void restoreFocus( submitId );

            return;
        }

        errors = result.status === 404 ? { link: result.error.message } : { key: result.error.message };
        void focusAfterUpdate( isOwner && result.status === 404 ? "manage-link" : "manage-key" );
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
            await recordManage( { ...FIRST_ENTRY, link: true }, result.data.slug );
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
            await recordManage( { ...FIRST_ENTRY, link: true }, result.data.slug, true );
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
        isUnreachable = false;
        errors = {};
        expired = null;

        await openOwnLink( entry.slug, entry.key );
    };

    /**
     * Opens the link of the address with the key the tab of the results hands over, unless the reader typed one.
     *
     * @param handed Management key of the link.
     * @author Claude
     */
    const openHanded = async ( handed: string ): Promise<void> =>
    {
        if ( addressedIdentifier === null || checking || key !== "" )
        {
            return;
        }

        key = handed;
        checking = true;

        await openOwnLink( addressedIdentifier, handed );
    };

    /**
     * Says under each empty field what to type, and moves the focus to the first one.
     *
     * @returns Whether a field was empty.
     * @author Claude
     */
    const refuseEmptyFields = (): boolean =>
    {
        const isLinkEmpty = isOwner && link.trim() === "";
        const isKeyEmpty = key.trim() === "";

        if ( !isLinkEmpty && !isKeyEmpty )
        {
            return false;
        }

        errors = {
            link: isLinkEmpty ? m.manage_link_missing() : undefined,
            key: isKeyEmpty ? m.manage_key_missing() : undefined
        };
        void focusAfterUpdate( isLinkEmpty ? "manage-link" : "manage-key" );

        return true;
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

        isUnreachable = false;

        const identifier = isOwner ? readIdentifier( link ) : "";
        const typedKey = key.trim();

        if ( checking || refuseEmptyFields() )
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

        const result = await searchLinks( typedKey, "", "", "", 1 );

        checking = false;

        if ( result.ok )
        {
            manager.open( "admin", typedKey, null );
            manager.results = result.data;
            await recordManage( FIRST_ENTRY, null, true );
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
        const canOpen = named !== null && named !== manager.deletedSlug && isLinkIdentifier( named );

        addressedIdentifier = canOpen ? named : null;
        link = addressedIdentifier ?? "";

        const known = remembered.links.find( ( entry ) => entry.slug === addressedIdentifier || entry.id === addressedIdentifier );

        if ( known )
        {
            void openRemembered( known );
        }
        else if ( addressedIdentifier !== null )
        {
            document.getElementById( "manage-key" )?.focus();

            return requestKey( ( handed ) => void openHanded( handed ) );
        }
    } );
</script>

<ManageHeader keyword={m.manage_keyword()} title={m.manage_title()} />

<PageLead text={lead} unavailableText={m.manage_unavailable_text()} focusId={isOwner ? "manage-link" : "manage-key"} />

<div class="grid grid-cols-1 items-start gap-x-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
    <div>

        {#if manager.deletedSlug}
            <div class="mt-6">
                <DeletedNotice slug={manager.deletedSlug} />
            </div>
        {/if}

        <div>
            <IssuedKeys />
        </div>

        {#if isOwner && remembered.links.length > 0}
            <div class="mt-6">
                <RememberedLinks busy={checking} onopen={openRemembered} />
            </div>
        {/if}

        <form
            class="mt-6 grid grid-cols-1 gap-5 rounded-xl border border-zinc-200 bg-white p-4 shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
            onsubmit={signIn}
        >
            <fieldset class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2">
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
                        oninput={() => ( errors.link = undefined )}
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
                    oninput={() => ( errors.key = undefined )}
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

            {#if isUnreachable}
                <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {m.common_error_network()}
                </P>
            {/if}

            <Button id={submitId} class={`gap-2 justify-self-end max-sm:justify-self-stretch ${ GLOW_BUTTON }`} type="submit" color="primary" shadow disabled={checking}>
                {#if checking}
                    <Spinner class="me-1" size="4" color="gray" />
                {:else}
                    <Icon name="key" />
                {/if}

                {#if isUnreachable}
                    {m.common_retry()}
                {:else}
                    {isOwner ? m.manage_submit_owner() : m.manage_submit_admin()}
                {/if}
            </Button>
        </form>

        {#if expired && isOwner}
            <div class="mt-6">
                <ExpiredKeyNotice identifier={expired.identifier} key={expired.key} deadline={expired.deadline} />
            </div>
        {/if}
    </div>

    <SideNote title={isOwner ? m.help_lost_key_title() : m.help_admin_key_title()}>
        <P class="text-sm text-inherit dark:text-inherit">
            {isOwner ? m.manage_key_lost( { grace: keyGrace() } ) : m.manage_admin_key_lost()}
            <A class="inline font-medium text-primary-700 max-sm:py-2 dark:text-primary-400" href={resolve( isOwner ? "/help#lost-key" : "/help#admin-key" )}>{m.manage_key_lost_help()}</A>
        </P>
    </SideNote>
</div>
