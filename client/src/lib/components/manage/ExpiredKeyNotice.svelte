<script lang="ts">
    /**
     * Way out of the sign-in for a creator whose API key expired less than 30 days ago: the API refuses the key
     * everywhere but on its own rotation, so the page offers to replace it, then opens the link with the new key,
     * shown once. The rotation answers no trust request: the link is read again with the new key to show it.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import { recordManage } from "#lib/utils/history.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import KeyRotationAlert from "./KeyRotationAlert.svelte";
    import { formatLocalDateTime } from "#lib/utils/format.js";
    import { getManagedLink, replaceLinkPart } from "#lib/api/manage.js";

    let { identifier, key, deadline }: { identifier: string; key: string; deadline: string } = $props();

    /**
     * Opens the link with the key the rotation issued.
     *
     * @param link Link answered by the rotation, with its new key.
     * @author Claude
     */
    const open = async ( link: Link ): Promise<void> =>
    {
        manager.open( "owner", key, null );
        manager.update( link );
        await recordManage( { query: "", state: "", page: 1, link: true }, link.slug, true );

        const result = await getManagedLink( link.id, manager.key );

        if ( result.ok )
        {
            manager.link = result.data;
        }
    };
</script>

<KeyRotationAlert
    title={m.manage_key_expired_title()}
    text={m.manage_key_expired_text( { date: formatLocalDateTime( deadline ) } )}
    label={m.manage_key_expired_run()}
    run={() => replaceLinkPart( identifier, key, "api-key" )}
    ondone={open}
/>
