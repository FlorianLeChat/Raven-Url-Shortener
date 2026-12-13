<script lang="ts">
    /**
     * Screen of the administrator: two tabs, the search of every link and the statistics of the instance. The tab
     * chosen last stays while the administrator opens a link and comes back. Only the chosen tab is rendered, so the
     * statistics, and the code of their charts, are loaded when their tab opens, never on the path of a search.
     *
     * @author Claude
     */
    import P from "flowbite-svelte/P.svelte";
    import LinkFinder from "./LinkFinder.svelte";
    import * as m from "#lib/locales/messages.js";
    import Tabs from "flowbite-svelte/Tabs.svelte";
    import ManageHeader from "./ManageHeader.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { clearManage } from "#lib/utils/history.js";
    import TabItem from "flowbite-svelte/TabItem.svelte";
    import { manager, type AdminTab } from "#lib/state/manager.svelte.js";

    /**
     * Keeps the tab the administrator chose. The click of its button reaches the item around it, since binding the
     * `selected` value of Flowbite's tabs to the shared state loops between their effects.
     *
     * @param tab Tab chosen.
     * @author Claude
     */
    const choose = ( tab: AdminTab ): void =>
    {
        manager.adminTab = tab;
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

<ManageHeader keyword={m.manage_search_keyword()} title={m.manage_admin_title()} lead={m.manage_admin_lead()} />

{#if manager.deletedSlug}
    <P class="mt-6 flex items-start gap-2 text-sm text-zinc-950 dark:text-zinc-100" role="status">
        <Icon name="check" class="mt-0.5 size-4 text-primary-700 dark:text-primary-400" />
        {m.manage_deleted( { slug: manager.deletedSlug } )}
    </P>
{/if}

<Tabs
    class="mt-6"
    tabStyle="underline"
    selected={manager.adminTab}
    classes={{ active: "dark:bg-transparent", content: "mt-6 bg-transparent p-0 dark:bg-transparent" }}
    aria-label={m.manage_admin_tabs()}
>
    <TabItem key="links" title={m.manage_admin_tab_links()} onclick={() => choose( "links" )}>
        <LinkFinder />
    </TabItem>

    <TabItem key="instance" title={m.manage_admin_tab_instance()} onclick={() => choose( "instance" )}>
        {#await import( "#lib/components/statistics/InstanceStatisticsCard.svelte" ) then { default: InstanceStatisticsCard }}
            <InstanceStatisticsCard />
        {:catch}
            <P class="text-sm text-red-700 dark:text-red-400" role="alert">{m.common_error_network()}</P>
        {/await}
    </TabItem>
</Tabs>

<div class="mt-6 flex justify-end max-sm:flex-col">
    <Button color="alternative" onclick={signOut}>{m.manage_sign_out()}</Button>
</div>
