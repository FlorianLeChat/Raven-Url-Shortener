<script lang="ts">
    /**
     * Actions on a managed link: replace its slug or its UUID when a short link leaked, disable
     * or enable it, and delete it. Replacing the slug or the UUID breaks the short links shared before and
     * deleting cannot be undone, so these ask once more. The key is replaced from its own tab (see KeySettings). The API accepts only the enabling and the deletion of a
     * disabled link, and refuses every action on a reported link waiting for its review, so the others stay locked
     * meanwhile. A trust request waiting for its review also locks the slug and the UUID for the creator. A creator can neither enable nor delete a link an administrator disabled after a report: the API says
     * so in its own words under the action, and every other outcome is said there too. Once the link is
     * deleted, the administrator steps back to their search and the creator to the sign-in, where a notice names it.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import ActionRow from "./ActionRow.svelte";
    import * as m from "#lib/locales/messages.js";
    import { isSingular } from "#lib/utils/format.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { clearManage, leaveLink } from "#lib/utils/history.js";
    import { isLinkLocked, isUnderReview, isAwaitingTrust } from "#lib/utils/manage.js";
    import { deleteLink, listKeyLinks, setLinkEnabled, replaceLinkPart } from "#lib/api/manage.js";

    let { link }: { link: ManagedLink } = $props();

    const titleId = $props.id();
    const isLocked = $derived( isLinkLocked( link ) );
    const isAddressLocked = $derived( isLocked || isAwaitingTrust( link ) );

    let keyLinks = $state<number | null>( null );

    const isLastLink = $derived( keyLinks === 1 );

    const deleteHelp = $derived.by( () =>
    {
        if ( link.options.apiKeyExpiresAt === null )
        {
            return m.manage_action_delete_help_keyless();
        }

        if ( keyLinks === null )
        {
            return m.manage_action_delete_help();
        }

        if ( isLastLink )
        {
            return m.manage_action_delete_help_last();
        }

        const count = keyLinks - 1;

        return isSingular( count )
            ? m.manage_action_delete_help_shared_one( { count } )
            : m.manage_action_delete_help_shared_other( { count } );
    } );

    /**
     * Reads how many links the management key opens before the question, so its line says what the deletion does to the
     * key. A key issued during the session that manages other links then stays in view, since it is shown nowhere else.
     * Without an answer the line keeps both cases.
     *
     * @author Claude
     */
    const readKeyLinks = async (): Promise<void> =>
    {
        if ( link.options.apiKeyExpiresAt === null )
        {
            return;
        }

        const links = await listKeyLinks( link.id, manager.key, 1 );

        keyLinks = links.ok ? links.data.total : null;
    };

    /**
     * Closes the deleted link: the administrator steps back to their search, the creator to the sign-in.
     *
     * @author Claude
     */
    const closeDeleted = (): void =>
    {
        const isAdmin = manager.role === "admin";

        manager.remove( isLastLink );

        if ( isAdmin )
        {
            leaveLink( page.state.manage, manager.searchEntry );
        }
        else
        {
            void clearManage();
        }
    };
</script>

<section
    class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-800">
        <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
            {m.manage_actions_title()}
        </Heading>
    </div>

    <div class="divide-y divide-zinc-200 dark:divide-zinc-800">
        <ActionRow
            title={link.enabled ? m.manage_action_disable() : m.manage_action_enable()}
            description={link.enabled ? m.manage_action_disable_help() : m.manage_action_enable_help()}
            label={link.enabled ? m.manage_action_disable_run() : m.manage_action_enable_run()}
            icon={link.enabled ? "lock" : "check"}
            disabled={isUnderReview( link )}
            run={() => setLinkEnabled( link.id, manager.key, !link.enabled )}
            success={( data ) => ( data.enabled ? m.manage_action_enable_done() : m.manage_action_disable_done() )}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={m.manage_action_slug()}
            description={m.manage_action_slug_help()}
            label={m.manage_action_slug_run()}
            confirmation={{ question: m.manage_action_slug_question( { slug: link.slug } ), label: m.manage_action_slug_confirm() }}
            icon="refresh"
            disabled={isAddressLocked}
            run={() => replaceLinkPart( link.id, manager.key, "slug" )}
            success={( data ) => m.manage_action_slug_done( { slug: data.slug } )}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={m.manage_action_id()}
            description={m.manage_action_id_help()}
            label={m.manage_action_id_run()}
            confirmation={{ question: m.manage_action_id_question( { slug: link.slug } ), label: m.manage_action_id_confirm() }}
            icon="refresh"
            disabled={isAddressLocked}
            run={() => replaceLinkPart( link.id, manager.key, "id" )}
            success={( data ) => m.manage_action_id_done( { id: data.id } )}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={m.manage_action_delete()}
            description={deleteHelp}
            label={m.manage_action_delete_run()}
            confirmation={{ question: m.manage_row_delete_title( { slug: link.slug } ), label: m.manage_action_delete_confirm() }}
            icon="trash"
            destructive
            disabled={isUnderReview( link )}
            prepare={readKeyLinks}
            run={() => deleteLink( link.id, manager.key )}
            ondone={closeDeleted}
        />
    </div>
</section>
