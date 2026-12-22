<script lang="ts">
    /**
     * Management page: the sign-in, the search of the administrator, or the link being managed, one screen at a time,
     * each rising in as it replaces the previous one. Leaving the page forgets the key, so it never outlives the visit
     * of the page, even inside the same tab. While a key it issued is still in view, or a setting is typed and not
     * saved, leaving asks first.
     *
     * Opening a link adds an entry to the history of the browser, with its slug in the address: the back button
     * closes it, and the forward button opens it again with the key in memory. The address follows the slug when it
     * changes. An entry left from a previous sign-in does nothing, since the key is gone.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import AdminHome from "./AdminHome.svelte";
    import { onDestroy, untrack } from "svelte";
    import * as m from "#lib/locales/messages.js";
    import ManageSignIn from "./ManageSignIn.svelte";
    import { getManagedLink } from "#lib/api/manage.js";
    import LinkManagement from "./LinkManagement.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { saveIssuedKeys } from "#lib/utils/secrets.js";
    import LeaveDialog from "#lib/components/ui/LeaveDialog.svelte";
    import { addressedLink, recordManage, type ManageEntry } from "#lib/utils/history.js";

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
        else if ( entry.link && manager.link === null )
        {
            void reopen( entry );
        }
    };

    $effect( () =>
    {
        const entry = page.state.manage;

        untrack( () => follow( entry ) );
    } );

    $effect( () =>
    {
        const slug = manager.link?.slug;

        untrack( () =>
        {
            const entry = page.state.manage;

            if ( slug !== undefined && entry?.link && addressedLink() !== slug )
            {
                void recordManage( entry, slug, true );
            }
        } );
    } );

    onDestroy( () =>
    {
        manager.signOut();
    } );
</script>

<LeaveDialog
    title={holdsKeys ? m.common_leave_title() : m.manage_leave_changes_title()}
    text={holdsKeys ? m.manage_leave_text() : m.manage_leave_changes_text()}
    hasUnsaved={holdsKeys || manager.hasUnsavedChanges}
    ondownload={holdsKeys ? () => saveIssuedKeys() : undefined}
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
