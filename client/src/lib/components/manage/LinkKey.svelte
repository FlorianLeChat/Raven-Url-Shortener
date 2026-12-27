<script lang="ts">
    /**
     * Key tab of a managed link: every link its API key manages, twenty a page, then the settings of the key (see KeySettings) and, for the creator, the form that
     * attaches another link to it. Each row opens a link or detaches it (see KeyLinkRow); the key a detachment issues
     * shows above the tabs. The administrator, who does not hold the key, reads the links and detaches them but gets
     * no form, since an attachment proves both keys.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { onMount } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import AttachForm from "./AttachForm.svelte";
    import KeyLinkRow from "./KeyLinkRow.svelte";
    import PageFooter from "./PageFooter.svelte";
    import KeySettings from "./KeySettings.svelte";
    import * as m from "#lib/locales/messages.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { formatApiDate } from "#lib/utils/format.js";
    import { ISSUED_KEYS_ID } from "#lib/config/manage.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import type { Link, LinkPage, ManagedLink } from "#lib/api/types.js";
    import { detachLink, listKeyLinks, getManagedLink, type ManageResult } from "#lib/api/manage.js";

    let { link }: { link: ManagedLink } = $props();

    const titleId = $props.id();

    let title = $state<HTMLElement | null>( null );

    let results = $state<LinkPage | null>( null );
    let loading = $state( true );
    let error = $state<string | null>( null );
    let running = $state<{ id: string; action: "open" | "detach" } | null>( null );
    let rowError = $state<{ id: string; text: string } | null>( null );

    const isShared = $derived( results !== null && results.total > 1 );
    const keyLead = $derived( results?.total === 1 ? m.manage_key_links_lead_one : m.manage_key_links_lead_other );

    /**
     * Tells why the API refused a request, in its own words.
     *
     * @param failure Failed answer of the API.
     * @author Claude
     */
    const describe = ( failure: Exclude<ManageResult<unknown>, { ok: true }> ): string =>
        ( failure.error === "network" ? m.common_error_network() : failure.error.message );

    /**
     * Reads a page of the links of the key. A page a detachment left empty gives way to the one before it.
     *
     * @param pageNumber Page to read, from 1.
     * @author Claude
     */
    const load = async ( pageNumber: number ): Promise<void> =>
    {
        loading = true;
        error = null;
        rowError = null;

        const result = await listKeyLinks( link.id, manager.key, pageNumber );

        loading = false;

        if ( !result.ok )
        {
            error = describe( result );
        }
        else if ( result.data.items.length === 0 && pageNumber > 1 )
        {
            await load( pageNumber - 1 );
        }
        else
        {
            results = result.data;
        }
    };

    /**
     * Opens another link of the key.
     *
     * @param row Link chosen.
     * @author Claude
     */
    const open = async ( row: Link ): Promise<void> =>
    {
        running = { id: row.id, action: "open" };
        rowError = null;

        const result = await getManagedLink( row.id, manager.key );

        running = null;

        if ( result.ok )
        {
            manager.openSibling( result.data );
        }
        else
        {
            rowError = { id: row.id, text: describe( result ) };
        }
    };

    /**
     * Gives a link a key of its own, reads the links of the key again, then moves the focus to the new key, shown once.
     *
     * @param row Link to detach.
     * @author Claude
     */
    const detach = async ( row: Link ): Promise<void> =>
    {
        running = { id: row.id, action: "detach" };
        rowError = null;

        const result = await detachLink( row.id, manager.key );

        running = null;

        if ( result.ok )
        {
            manager.detach( result.data );
            await load( row.id === link.id ? 1 : results?.page ?? 1 );
            document.getElementById( ISSUED_KEYS_ID )?.focus();
        }
        else
        {
            rowError = { id: row.id, text: describe( result ) };
        }
    };

    /**
     * Reads a page the reader asked for, by its number or again after a failure, then moves the focus to the title of the
     * card, above its first link.
     *
     * @param pageNumber Page to read, from 1.
     * @author Claude
     */
    const turn = async ( pageNumber: number ): Promise<void> =>
    {
        await load( pageNumber );
        title?.focus();
    };

    onMount( () =>
    {
        void load( 1 );
    } );
</script>

<div class="grid gap-6">
    <section
        class="rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
        aria-labelledby={titleId}
        aria-busy={loading}
    >
        <div class="scroll-mt-24 border-b border-zinc-200 px-4 py-3 dark:border-zinc-800" tabindex="-1" bind:this={title}>
            <Heading class="text-base font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
                {m.manage_key_links_title()}
            </Heading>

            {#if link.options.apiKeyExpiresAt}
                <P class="mt-0.5 max-w-reading text-sm text-zinc-600 dark:text-zinc-400">
                    {keyLead( { date: formatApiDate( link.options.apiKeyExpiresAt ) } )}
                </P>
            {/if}
        </div>

        {#if error}
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                <P class="flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {error}
                </P>

                <Button
                    class="min-h-11 sm:min-h-0"
                    size="xs"
                    color="alternative"
                    onclick={() => void turn( results?.page ?? 1 )}
                >
                    {m.common_retry()}
                </Button>
            </div>
        {:else if results}
            <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
                {#each results.items as row ( row.id )}
                    <KeyLinkRow
                        link={row}
                        isCurrent={row.id === link.id}
                        {isShared}
                        running={running?.id === row.id ? running.action : null}
                        disabled={running !== null || loading}
                        error={rowError?.id === row.id ? rowError.text : null}
                        onopen={() => open( row )}
                        ondetach={() => detach( row )}
                    />
                {/each}
            </ul>

            <PageFooter {results} disabled={loading} onturn={turn} />
        {:else}
            <P class="flex items-center gap-2 px-4 py-6 text-sm text-zinc-600 dark:text-zinc-400" role="status">
                <Spinner size="4" color="gray" />
                {m.manage_key_links_loading()}
            </P>
        {/if}
    </section>

    <KeySettings {link} />

    {#if manager.role === "owner"}
        <AttachForm onattach={() => load( 1 )} />
    {/if}
</div>
