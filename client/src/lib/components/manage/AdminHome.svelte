<script lang="ts">
    /**
     * Screen of the administrator: five tabs, the search of every link, the reports and trust requests to review, the
     * statistics of the instance, its settings and its access keys. What waits for a review is read as soon as the
     * screen opens, so its tab says how much there is. The tab chosen last stays while the administrator opens a link
     * and comes back. Only the chosen tab is rendered, so the statistics, and the code of their charts, are loaded when
     * their tab opens, never on the path of a search. The button forgetting the key sits beside the title, where the
     * screen of a link puts its own, so it stays in the same place whatever the tab.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import AccessKeys from "./AccessKeys.svelte";
    import IssuedKeys from "./IssuedKeys.svelte";
    import LinkFinder from "./LinkFinder.svelte";
    import { tabKeys } from "#lib/utils/tabs.js";
    import * as m from "#lib/locales/messages.js";
    import ReviewQueue from "./ReviewQueue.svelte";
    import Tabs from "flowbite-svelte/Tabs.svelte";
    import ManageHeader from "./ManageHeader.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import DeletedNotice from "./DeletedNotice.svelte";
    import { loadReviews } from "#lib/utils/manage.js";
    import { clearManage } from "#lib/utils/history.js";
    import { formatNumber } from "#lib/utils/format.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import TabItem from "flowbite-svelte/TabItem.svelte";
    import { ADMIN_HELP_ID } from "#lib/config/legal.js";
    import InstanceSettings from "./InstanceSettings.svelte";
    import ChangeMark from "#lib/components/ui/ChangeMark.svelte";
    import NewTabMark from "#lib/components/ui/NewTabMark.svelte";
    import { manager, type AdminTab } from "#lib/state/manager.svelte.js";

    const reviewCount = $derived( manager.reviews === null
        ? 0
        : manager.reviews.reports.total + manager.reviews.trustRequests.total );

    const reviewTitle = $derived( reviewCount === 0
        ? m.manage_admin_tab_reviews()
        : m.manage_admin_tab_reviews_count( { count: formatNumber( reviewCount ) } ) );

    onMount( () =>
    {
        void loadReviews();
    } );

    /**
     * Keeps the tab the administrator chose, and takes away the notice of the link deleted before. The click of its
     * button reaches the item around it, since binding the `selected` value of Flowbite's tabs to the shared state
     * loops between their effects.
     *
     * @param tab Tab chosen.
     * @author Claude
     */
    const choose = ( tab: AdminTab ): void =>
    {
        manager.adminTab = tab;
        manager.deletedSlug = null;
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

<div class="flex items-start justify-between gap-x-6 gap-y-4 max-sm:flex-col max-sm:gap-y-1">
    <div class="min-w-0">
        <ManageHeader keyword={m.manage_search_keyword()} title={m.manage_admin_title()} />
    </div>

    <div class="flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2 max-sm:w-full max-sm:justify-between">
        <A class="gap-1 py-0.5 text-sm text-primary-700 dark:text-primary-400 max-sm:min-h-11" href={resolve( `/help#${ ADMIN_HELP_ID }` )} target="_blank">
            {m.manage_admin_help()}
            <NewTabMark />
        </A>

        <Button class="max-sm:min-h-11 max-sm:px-3 max-sm:py-2 max-sm:text-xs" color="alternative" onclick={() => manager.requestLeave( signOut )}>{m.manage_sign_out()}</Button>
    </div>
</div>

{#if manager.deletedSlug}
    <div class="mt-6">
        <DeletedNotice slug={manager.deletedSlug} />
    </div>
{/if}

<IssuedKeys />

<Tabs
    class="mt-6 max-sm:mt-2 max-sm:justify-between max-sm:space-x-0 max-sm:[&_button]:min-w-11 max-sm:[&_button]:px-1!"
    tabStyle="underline"
    selected={manager.adminTab}
    classes={{ active: "dark:bg-transparent", content: "mt-6 min-h-dvh bg-transparent p-0 dark:bg-transparent" }}
    aria-label={m.manage_admin_tabs()}
    {@attach tabKeys}
>
    <TabItem key="links" title={m.common_links()} onclick={() => choose( "links" )}>
        <LinkFinder />
    </TabItem>

    <TabItem key="reviews" title={reviewTitle} onclick={() => choose( "reviews" )}>
        <ReviewQueue />
    </TabItem>

    <TabItem key="instance" title={m.manage_admin_tab_instance()} onclick={() => choose( "instance" )}>
        {#await import( "#lib/components/statistics/InstanceStatisticsCard.svelte" )}
            <P class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-400" role="status">
                <Spinner size="4" color="gray" />
                {m.statistics_loading()}
            </P>
        {:then { default: InstanceStatisticsCard }}
            <InstanceStatisticsCard />
        {:catch}
            <P class="text-sm text-red-700 dark:text-red-400" role="alert">{m.common_error_network()}</P>
        {/await}
    </TabItem>

    <TabItem key="settings" onclick={() => choose( "settings" )}>
        {#snippet titleSlot()}
            <span class="inline-flex items-center gap-1.5">
                {m.manage_admin_tab_settings()}

                {#if manager.hasSettingsChanges}
                    <ChangeMark />
                {/if}
            </span>
        {/snippet}

        <InstanceSettings />
    </TabItem>

    <TabItem key="keys" title={m.manage_admin_tab_keys()} onclick={() => choose( "keys" )}>
        <AccessKeys />
    </TabItem>
</Tabs>
