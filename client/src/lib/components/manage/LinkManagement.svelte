<script lang="ts">
    /**
     * Management of one link: which link it is, the alerts about its API key, the keys just issued, shown once, then its
     * tabs, so the reader sees one part at a time: the overview with the trust, the settings with the actions, the links of its key
     * when it has one, and the statistics. The tab chosen last stays while the administrator opens another link from
     * the search; a link opened from the list of its key starts on its overview. Only the chosen tab is rendered, so
     * the statistics, and the code of their charts, load when their tab opens. The administrator goes back to the
     * search, as the back button of the browser does; the creator signs out, which forgets the key and takes the link
     * out of the address.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import LinkKey from "./LinkKey.svelte";
    import P from "flowbite-svelte/P.svelte";
    import IssuedKeys from "./IssuedKeys.svelte";
    import TrustPanel from "./TrustPanel.svelte";
    import { tabKeys } from "#lib/utils/tabs.js";
    import * as m from "#lib/locales/messages.js";
    import LinkActions from "./LinkActions.svelte";
    import Tabs from "flowbite-svelte/Tabs.svelte";
    import { keyGrace } from "#lib/utils/limits.js";
    import LinkIdentity from "./LinkIdentity.svelte";
    import LinkOverview from "./LinkOverview.svelte";
    import LinkSettings from "./LinkSettings.svelte";
    import ManageHeader from "./ManageHeader.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import TabItem from "flowbite-svelte/TabItem.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { replaceLinkPart } from "#lib/api/manage.js";
    import KeyRotationAlert from "./KeyRotationAlert.svelte";
    import { API_KEY_WARNING_DAYS } from "#lib/config/manage.js";
    import { clearManage, leaveLink } from "#lib/utils/history.js";
    import { readApiDate, formatApiDate } from "#lib/utils/format.js";
    import { manager, type LinkTab } from "#lib/state/manager.svelte.js";

    let { link }: { link: ManagedLink } = $props();

    /**
     * One day, in milliseconds.
     *
     * @author Claude
     */
    const DAY = 86_400_000;

    const isAdmin = $derived( manager.role === "admin" );
    const keyExpiresAt = $derived( link.options.apiKeyExpiresAt );
    const isKeyExpiring = $derived( keyExpiresAt !== null
        && readApiDate( keyExpiresAt ).getTime() - Date.now() < API_KEY_WARNING_DAYS * DAY );

    const tab = $derived( keyExpiresAt === null && manager.linkTab === "key" ? "overview" : manager.linkTab );

    /**
     * Keeps the tab the reader chose, as the screen of the administrator does (see AdminHome).
     *
     * @param chosen Tab chosen.
     * @author Claude
     */
    const choose = ( chosen: LinkTab ): void =>
    {
        manager.linkTab = chosen;
    };

    /**
     * Brings the administrator back to their search.
     *
     * @author Claude
     */
    const backToSearch = (): void =>
    {
        manager.close();
        leaveLink( page.state.manage, manager.searchEntry );
    };

    /**
     * Brings the address back to the sign-in, then forgets the key, in that order: a sign-in mounted while the address
     * still names a remembered link would open it again at once.
     *
     * @author Claude
     */
    const signOut = async (): Promise<void> =>
    {
        await clearManage();
        manager.signOut();
    };
</script>

<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div>
        <ManageHeader keyword={m.manage_link_keyword()} title={m.manage_link_title()} lead={isAdmin ? m.manage_link_lead_admin() : m.manage_link_lead()} />
    </div>

    {#if isAdmin}
        <Button class="gap-2" color="alternative" onclick={backToSearch}>
            <Icon name="back" />
            {m.manage_back_to_search()}
        </Button>
    {:else}
        <Button color="alternative" onclick={() => manager.requestLeave( signOut )}>{m.manage_sign_out()}</Button>
    {/if}
</div>

<LinkIdentity {link} />

{#if keyExpiresAt && isKeyExpiring}
    <div class="mt-6">
        <KeyRotationAlert
            title={m.manage_key_expiring_title( { date: formatApiDate( keyExpiresAt ) } )}
            text={m.manage_key_expiring_text( { grace: keyGrace() } )}
            label={m.manage_key_expiring_run()}
            run={() => replaceLinkPart( link.id, manager.key, "api-key" )}
            ondone={( data ) => manager.update( data )}
        />
    </div>
{/if}

<IssuedKeys />

<Tabs
    class="mt-6"
    tabStyle="underline"
    selected={tab}
    classes={{ active: "dark:bg-transparent", content: "mt-6 bg-transparent p-0 dark:bg-transparent" }}
    aria-label={m.manage_link_tabs()}
    {@attach tabKeys}
>
    <TabItem key="overview" title={m.manage_link_tab_overview()} onclick={() => choose( "overview" )}>
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
            <LinkOverview {link} />

            <TrustPanel {link} />
        </div>
    </TabItem>

    <TabItem key="settings" title={m.manage_link_tab_settings()} onclick={() => choose( "settings" )}>
        <div class="grid gap-6">
            <LinkSettings {link} />

            <LinkActions {link} />
        </div>
    </TabItem>

    {#if keyExpiresAt}
        <TabItem key="key" title={m.manage_link_tab_key()} onclick={() => choose( "key" )}>
            <LinkKey {link} />
        </TabItem>
    {/if}

    <TabItem key="statistics" title={m.manage_link_tab_statistics()} onclick={() => choose( "statistics" )}>
        {#await import( "#lib/components/statistics/LinkStatisticsCard.svelte" ) then { default: LinkStatisticsCard }}
            <LinkStatisticsCard {link} />
        {:catch}
            <P class="text-sm text-red-700 dark:text-red-400" role="alert">{m.common_error_network()}</P>
        {/await}
    </TabItem>
</Tabs>
