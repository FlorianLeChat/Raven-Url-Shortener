<script lang="ts">
    /**
     * Management of one link: the alerts about its API key, the key just issued by a rotation, shown once, then
     * three tabs, so the reader sees one part at a time: the overview with the trust, the settings with the actions,
     * and the statistics. The tab chosen last stays while the reader opens another link. Only the chosen tab is
     * rendered, so the statistics, and the code of their charts, load when their tab opens. The administrator goes
     * back to the search, as the back button of the browser does; the creator signs out, which forgets the key and
     * takes the link out of the address.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import P from "flowbite-svelte/P.svelte";
    import TrustPanel from "./TrustPanel.svelte";
    import * as m from "#lib/locales/messages.js";
    import Tabs from "flowbite-svelte/Tabs.svelte";
    import LinkActions from "./LinkActions.svelte";
    import LinkOverview from "./LinkOverview.svelte";
    import LinkSettings from "./LinkSettings.svelte";
    import ManageHeader from "./ManageHeader.svelte";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import TabItem from "flowbite-svelte/TabItem.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { replaceLinkPart } from "#lib/api/manage.js";
    import KeyRotationAlert from "./KeyRotationAlert.svelte";
    import { API_KEY_WARNING_DAYS } from "#lib/config/manage.js";
    import { clearManage, leaveLink } from "#lib/utils/history.js";
    import SecretRow from "#lib/components/results/SecretRow.svelte";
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

    /**
     * Keeps the tab the reader chose, as the screen of the administrator does (see AdminHome).
     *
     * @param tab Tab chosen.
     * @author Claude
     */
    const choose = ( tab: LinkTab ): void =>
    {
        manager.linkTab = tab;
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
     * Forgets the key and brings the address back to the sign-in.
     *
     * @author Claude
     */
    const signOut = (): void =>
    {
        manager.signOut();
        void clearManage();
    };
</script>

<div class="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
    <div>
        <ManageHeader keyword={m.manage_link_keyword()} title={m.manage_link_title()} lead={isAdmin ? m.manage_link_lead_admin() : m.manage_link_lead()} />
    </div>

    {#if isAdmin}
        <Button class="gap-2 max-sm:w-full" color="alternative" onclick={backToSearch}>
            <Icon name="back" />
            {m.manage_back_to_search()}
        </Button>
    {:else}
        <Button class="max-sm:w-full" color="alternative" onclick={signOut}>{m.manage_sign_out()}</Button>
    {/if}
</div>

{#if keyExpiresAt && isKeyExpiring}
    <div class="mt-6">
        <KeyRotationAlert
            title={m.manage_key_expiring_title( { date: formatApiDate( keyExpiresAt ) } )}
            text={m.manage_key_expiring_text()}
            label={m.manage_key_expiring_run()}
            run={() => replaceLinkPart( link.id, manager.key, "api-key" )}
            ondone={( data ) => manager.update( data )}
        />
    </div>
{/if}

{#if manager.issuedKey}
    <Alert class="mt-6 flex items-start gap-3 border border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
        {#snippet icon()}
            <Icon name="alert" class="mt-0.5 size-4.5" />
        {/snippet}

        <div class="grid flex-1 gap-3">
            <p>
                <strong class="block font-semibold">{m.manage_key_issued_title()}</strong>
                {isAdmin ? m.manage_key_issued_text_admin() : m.manage_key_issued_text()}
            </p>

            <dl>
                <SecretRow label={m.results_api_key()} value={manager.issuedKey} slug={link.slug} />
            </dl>
        </div>
    </Alert>
{/if}

<Tabs
    class="mt-6"
    tabStyle="underline"
    selected={manager.linkTab}
    classes={{ active: "dark:bg-transparent", content: "mt-6 bg-transparent p-0 dark:bg-transparent" }}
    aria-label={m.manage_link_tabs()}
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

    <TabItem key="statistics" title={m.manage_link_tab_statistics()} onclick={() => choose( "statistics" )}>
        {#await import( "#lib/components/statistics/LinkStatisticsCard.svelte" ) then { default: LinkStatisticsCard }}
            <LinkStatisticsCard {link} />
        {:catch}
            <P class="text-sm text-red-700 dark:text-red-400" role="alert">{m.common_error_network()}</P>
        {/await}
    </TabItem>
</Tabs>
