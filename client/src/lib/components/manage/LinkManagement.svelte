<script lang="ts">
    /**
     * Management of one link: the key just issued by a rotation, shown once, the overview, then the settings, the
     * actions and the trust, from the most used to the least. From 1024px the overview and the trust sit in a side
     * column beside the settings and the actions. The administrator goes back to the search, as the back button of the
     * browser does; the creator signs out, which forgets the key and takes the link out of the address.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import TrustPanel from "./TrustPanel.svelte";
    import * as m from "#lib/locales/messages.js";
    import LinkActions from "./LinkActions.svelte";
    import LinkOverview from "./LinkOverview.svelte";
    import LinkSettings from "./LinkSettings.svelte";
    import ManageHeader from "./ManageHeader.svelte";
    import Alert from "flowbite-svelte/Alert.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import type { ManagedLink } from "#lib/api/types.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import SecretRow from "#lib/components/results/SecretRow.svelte";
    import { clearManage, leaveLink } from "#lib/utils/history.js";

    let { link }: { link: ManagedLink } = $props();

    const isAdmin = $derived( manager.role === "admin" );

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

<div class="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem] lg:grid-rows-[auto_1fr]">
    <div class="lg:col-start-2 lg:row-start-1">
        <LinkOverview {link} />
    </div>

    <div class="grid gap-6 lg:col-start-1 lg:row-span-2 lg:row-start-1">
        <LinkSettings {link} />

        <LinkActions {link} />
    </div>

    <div class="lg:col-start-2 lg:row-start-2">
        <TrustPanel {link} />
    </div>
</div>
