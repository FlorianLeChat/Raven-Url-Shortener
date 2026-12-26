<script lang="ts">
    /**
     * Management page: the sign-in, the search of the administrator, or the link being managed, one screen at a time,
     * each rising in as it replaces the previous one. The key stays in memory while the reader visits the other pages
     * of the site: coming back opens the screen they left, read again, and the link of the header opens the link of the
     * creator or the search of the administrator. Signing out, closing the tab or loading the page again forgets it.
     * While a key it issued is still in view, or a setting is typed and not saved, leaving asks first, then drops both.
     *
     * Opening a link adds an entry to the history of the browser, with its slug in the address: the back button closes
     * it, and the forward button opens it again with the key in memory. The address follows the slug when it changes
     * and the tab in view, so a reloaded address opens on it after the sign-in. An entry left from a previous sign-in
     * does nothing, since the key is gone.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import AdminHome from "./AdminHome.svelte";
    import * as m from "#lib/locales/messages.js";
    import { afterNavigate } from "$app/navigation";
    import ManageSignIn from "./ManageSignIn.svelte";
    import { openAsAdmin } from "#lib/utils/manage.js";
    import LinkManagement from "./LinkManagement.svelte";
    import { onMount, onDestroy, untrack } from "svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { saveIssuedKeys } from "#lib/utils/secrets.js";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import { searchLinks, getManagedLink } from "#lib/api/manage.js";
    import {
        alignManage,
        clearManage,
        FIRST_ENTRY,
        recordManage,
        addressedLink,
        adoptAddressedTab,
        type ManageEntry
    } from "#lib/utils/history.js";

    const holdsKeys = $derived( manager.issuedKeys.length > 0 );

    const screen = $derived.by( () =>
    {
        if ( manager.link !== null )
        {
            return "link";
        }

        return manager.role === "admin" ? "search" : "sign-in";
    } );

    /**
     * Opens again the link the address names, when the forward button returns to it, or falls back to the search
     * when the API no longer answers it.
     *
     * @param entry Entry the browser returned to.
     * @author Claude
     */
    const reopen = async ( entry: ManageEntry ): Promise<void> =>
    {
        const identifier = addressedLink();
        const result = identifier === null ? null : await getManagedLink( identifier, manager.key );

        if ( result?.ok )
        {
            manager.link = result.data;
            manager.deletedSlug = null;

            return;
        }

        await recordManage( { ...entry, link: false }, null, true );
    };

    /**
     * Tells whether the address names the open link.
     *
     * @author Claude
     */
    const isAddressed = (): boolean =>
    {
        const named = addressedLink();

        return manager.link !== null && ( named === manager.link.slug || named === manager.link.id );
    };

    /**
     * Shows the screen of the entry the browser moved to.
     *
     * @param entry Entry of the history, or `undefined` for one the page did not write.
     * @author Claude
     */
    const follow = ( entry: ManageEntry | undefined ): void =>
    {
        if ( manager.role === null || entry === undefined )
        {
            return;
        }

        if ( !entry.link && manager.link !== null )
        {
            manager.close();
        }
        else if ( entry.link && ( manager.link === null || ( manager.role === "admin" && !isAddressed() ) ) )
        {
            void reopen( entry );
        }
    };

    $effect( () =>
    {
        const entry = page.state.manage;

        untrack( () => follow( entry ) );
    } );

    /**
     * Shows the session kept in memory when a link of the site leads back to the page. An address naming another link
     * than the one of the creator needs its key, so it signs them out first; the administrator goes to their search,
     * then to the link named.
     *
     * @author Claude
     */
    const resume = async (): Promise<void> =>
    {
        const named = addressedLink();
        const { link, role } = manager;
        const namesAnother = named !== null && !isAddressed();

        if ( role === "admin" )
        {
            manager.close();
            await recordManage( manager.searchEntry, null, true );

            if ( named !== null )
            {
                await openAsAdmin( named );
            }

            return;
        }

        if ( link === null || namesAnother )
        {
            manager.signOut();
            adoptAddressedTab();

            return;
        }

        await recordManage( { ...FIRST_ENTRY, link: true }, link.slug, true );
    };

    /**
     * Reads the page of the search again, since its links may have changed while the administrator was on another page.
     * Without an answer the links stay as they were.
     *
     * @author Claude
     */
    const refreshSearch = async (): Promise<void> =>
    {
        const { key, query, stateFilter, sort, results } = manager;

        if ( results === null )
        {
            return;
        }

        const result = await searchLinks( key, query, stateFilter, sort, results.page );

        if ( result.ok && manager.key === key && manager.results === results )
        {
            manager.results = result.data;
        }
    };

    /**
     * Reads the open link again, since it may have changed while the reader was on another page. A key or a link the
     * API no longer knows brings the creator back to the sign-in; without an answer the link stays as it was.
     *
     * @author Claude
     */
    const refreshLink = async (): Promise<void> =>
    {
        const { key, link } = manager;

        if ( link === null )
        {
            return;
        }

        const result = await getManagedLink( link.id, key );
        const isGone = !result.ok && result.error !== "network" && [ 401, 404 ].includes( result.status );

        if ( manager.key !== key || manager.link?.id !== link.id )
        {
            return;
        }

        if ( result.ok )
        {
            manager.link = result.data;
        }
        else if ( isGone && manager.role === "owner" )
        {
            await clearManage();
            manager.signOut();
        }
    };

    afterNavigate( async ( { type } ) =>
    {
        if ( manager.role === null || type === "goto" )
        {
            return;
        }

        if ( page.state.manage === undefined )
        {
            await resume();
        }
    } );

    $effect( () =>
    {
        const entry = page.state.manage;
        const slug = manager.link?.slug ?? null;
        const { addressTab, addressSection } = manager;

        untrack( () =>
        {
            const isSettled = addressTab === manager.addressTab && addressSection === manager.addressSection;

            if ( manager.role !== null && isSettled )
            {
                alignManage( entry, slug );
            }
        } );
    } );

    onMount( () =>
    {
        if ( manager.role === null )
        {
            adoptAddressedTab();
        }

        void refreshLink();
        void refreshSearch();
    } );

    onDestroy( () =>
    {
        manager.pause();
    } );
</script>

<LeaveDialog
    title={holdsKeys ? m.common_leave_title() : m.manage_leave_changes_title()}
    text={holdsKeys ? m.manage_leave_text() : m.manage_leave_changes_text()}
    hasUnsaved={holdsKeys || manager.hasUnsavedChanges}
    ondownload={holdsKeys ? () => saveIssuedKeys() : undefined}
    keepsDocument
    bind:pending={manager.pendingLeave}
/>

{#key `${ screen }-${ manager.opened }`}
    <div class="motion-safe:animate-rise">
        {#if manager.link !== null}
            <LinkManagement link={manager.link} />
        {:else if screen === "search"}
            <AdminHome />
        {:else}
            <ManageSignIn />
        {/if}
    </div>
{/key}
