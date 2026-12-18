<script lang="ts">
    /**
     * Actions on a managed link: replace its slug or its UUID when a short link leaked, replace its API key, disable
     * or enable it, and delete it. Replacing the slug or the UUID breaks the short links shared before, and deleting
     * cannot be undone, so these ask once more. The API refuses every action but enabling on a disabled link, and every
     * action on a reported link waiting for its review, so these stay locked meanwhile. A creator cannot enable a link an administrator disabled after a report: the API
     * says so in its own words under the action, and every other outcome is said there too. Once the link is
     * deleted, the administrator steps back to their search and the creator to the sign-in, where a notice names it.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import ActionRow from "./ActionRow.svelte";
    import * as m from "#lib/locales/messages.js";
    import { isLinkLocked } from "#lib/utils/manage.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { clearManage, leaveLink } from "#lib/utils/history.js";
    import { deleteLink, setLinkEnabled, replaceLinkPart } from "#lib/api/manage.js";

    let { link }: { link: ManagedLink } = $props();

    const titleId = $props.id();
    const isLocked = $derived( isLinkLocked( link ) );

    /**
     * Closes the deleted link: the administrator steps back to their search, the creator, whose key died with the
     * link, to the sign-in.
     *
     * @author Claude
     */
    const removeLink = (): void =>
    {
        const isAdmin = manager.role === "admin";

        manager.remove();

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
            title={m.manage_action_slug()}
            description={m.manage_action_slug_help()}
            label={m.manage_action_slug_run()}
            confirmation={m.manage_action_slug_confirm()}
            icon="refresh"
            disabled={isLocked}
            run={() => replaceLinkPart( link.id, manager.key, "slug" )}
            success={( data ) => m.manage_action_slug_done( { slug: data.slug } )}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={m.manage_action_id()}
            description={m.manage_action_id_help()}
            label={m.manage_action_id_run()}
            confirmation={m.manage_action_id_confirm()}
            icon="refresh"
            disabled={isLocked}
            run={() => replaceLinkPart( link.id, manager.key, "id" )}
            success={( data ) => m.manage_action_id_done( { id: data.id } )}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={m.manage_action_key()}
            description={m.manage_action_key_help()}
            label={m.manage_action_key_run()}
            icon="key"
            disabled={isLocked}
            run={() => replaceLinkPart( link.id, manager.key, "api-key" )}
            success={() => m.manage_action_key_done()}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={link.enabled ? m.manage_action_disable() : m.manage_action_enable()}
            description={link.enabled ? m.manage_action_disable_help() : m.manage_action_enable_help()}
            label={link.enabled ? m.manage_action_disable_run() : m.manage_action_enable_run()}
            icon={link.enabled ? "lock" : "check"}
            disabled={link.reported}
            run={() => setLinkEnabled( link.id, manager.key, !link.enabled )}
            success={( data ) => ( data.enabled ? m.manage_action_enable_done() : m.manage_action_disable_done() )}
            ondone={( data ) => manager.update( data )}
        />

        <ActionRow
            title={m.manage_action_delete()}
            description={m.manage_action_delete_help()}
            label={m.manage_action_delete_run()}
            confirmation={m.manage_action_delete_confirm()}
            icon="trash"
            destructive
            disabled={isLocked}
            run={() => deleteLink( link.id, manager.key )}
            ondone={removeLink}
        />
    </div>
</section>
