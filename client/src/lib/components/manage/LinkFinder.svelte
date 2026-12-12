<script lang="ts">
    /**
     * Search of the administrator: every link of the instance, the most recent first, narrowed by a part of its slug
     * or of its target address, or by its UUID, twenty a page. Opening a link reads it for its management with the
     * administrator API key; a link the API refuses, such as one waiting for the review of a report, says why on its
     * own row. The search and its page stay in the session, so coming back from a link finds them again. Each search and
     * each page adds an entry to the history of the browser, with the search in the address, so its back and forward
     * buttons move between them.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { untrack } from "svelte";
    import { page } from "$app/state";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import * as m from "#lib/locales/messages.js";
    import ManageHeader from "./ManageHeader.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { formatNumber, isSingular } from "#lib/utils/format.js";
    import { searchLinks, getManagedLink } from "#lib/api/manage.js";
    import { clearManage, recordManage } from "#lib/utils/history.js";

    const titleId = $props.id();

    let query = $state( manager.query );
    let searching = $state( false );
    let opening = $state<string | null>( null );
    let error = $state<string | null>( null );
    let rowErrors = $state<Record<string, string>>( {} );

    const results = $derived( manager.results );
    const pageCount = $derived( results ? Math.max( 1, Math.ceil( results.total / results.pageSize ) ) : 1 );
    const total = $derived( results?.total ?? 0 );

    /**
     * Asks the API for a page of links matching the search typed last.
     *
     * @param pageNumber Page of results, from 1.
     * @param isRecorded Whether the search adds an entry to the history, which a move in the history does not.
     * @author Claude
     */
    const search = async ( pageNumber: number, isRecorded = true ): Promise<void> =>
    {
        searching = true;
        error = null;
        rowErrors = {};

        const result = await searchLinks( manager.key, query.trim(), pageNumber );

        searching = false;

        if ( result.ok )
        {
            manager.query = query.trim();
            manager.results = result.data;

            if ( isRecorded )
            {
                await recordManage( manager.searchEntry, null );
            }
        }
        else
        {
            error = result.error === "network" ? m.common_error_network() : result.error.message;
        }
    };

    /**
     * Starts a new search from its first page.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const submit = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        void search( 1 );
    };

    /**
     * Opens a link for its management, or tells on its row why the API refused it.
     *
     * @param id UUID of the link.
     * @author Claude
     */
    const open = async ( id: string ): Promise<void> =>
    {
        opening = id;

        const result = await getManagedLink( id, manager.key );

        opening = null;

        if ( result.ok )
        {
            manager.link = result.data;
            manager.deletedSlug = null;
            await recordManage( { ...manager.searchEntry, link: true }, result.data.slug );
        }
        else
        {
            rowErrors = { ...rowErrors, [ id ]: result.error === "network" ? m.common_error_network() : result.error.message };
        }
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

    $effect( () =>
    {
        const entry = page.state.manage;

        untrack( () =>
        {
            const isSameSearch = entry?.query === manager.query && entry.page === manager.searchEntry.page;

            if ( entry === undefined || entry.link || isSameSearch || manager.role !== "admin" )
            {
                return;
            }

            query = entry.query;
            void search( entry.page, false );
        } );
    } );
</script>

<ManageHeader keyword={m.manage_search_keyword()} title={m.manage_search_title()} lead={m.manage_search_lead()} />

{#if manager.deletedSlug}
    <P class="mt-6 flex items-start gap-2 text-sm text-zinc-950 dark:text-zinc-100" role="status">
        <Icon name="check" class="mt-0.5 size-4 text-primary-700 dark:text-primary-400" />
        {m.manage_deleted( { slug: manager.deletedSlug } )}
    </P>
{/if}

<section
    class="mt-6 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <form class="flex flex-wrap items-end gap-3 border-b border-zinc-200 p-4 dark:border-zinc-800" role="search" onsubmit={submit}>
        <div class="min-w-0 grow basis-64">
            <Label class="mb-1.5" for="manage-search">{m.manage_search_label()}</Label>

            <Input id="manage-search" type="search" placeholder={m.manage_search_placeholder()} bind:value={query} autocomplete="off" />
        </div>

        <Button class="gap-2 max-sm:w-full" type="submit" color="alternative" disabled={searching}>
            {#if searching}
                <Spinner class="me-1" size="4" color="gray" />
            {/if}

            {m.manage_search_submit()}
        </Button>
    </form>

    <h2 class="sr-only" id={titleId}>{m.manage_search_results()}</h2>

    {#if error}
        <P class="flex items-start gap-1.5 px-4 py-3 text-sm text-red-700 dark:text-red-400" role="alert">
            <Icon name="error" class="mt-0.5 size-3.5" />
            {error}
        </P>
    {:else if results && results.items.length === 0}
        <P class="px-4 py-6 text-zinc-600 dark:text-zinc-400">{m.manage_search_empty()}</P>
    {:else if results}
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
            {#each results.items as link ( link.id )}
                <li class="grid gap-2 px-4 py-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-center md:gap-4">
                    <div class="min-w-0">
                        <P class="truncate font-mono font-medium text-zinc-950 dark:text-zinc-50">{link.slug}</P>

                        <P class="truncate text-sm text-zinc-600 dark:text-zinc-400">{link.url}</P>

                        {#if rowErrors[ link.id ]}
                            <P class="mt-1 flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400" role="alert">
                                <Icon name="error" class="mt-0.5 size-3.5" />
                                {rowErrors[ link.id ]}
                            </P>
                        {/if}
                    </div>

                    <div class="flex flex-wrap items-center gap-3 md:justify-end">
                        <LinkBadges {link} />

                        <Button
                            class="gap-1.5"
                            size="xs"
                            color="alternative"
                            disabled={opening !== null}
                            aria-label={m.manage_search_open_label( { slug: link.slug } )}
                            onclick={() => open( link.id )}
                        >
                            {#if opening === link.id}
                                <Spinner size="4" color="gray" />
                            {/if}

                            {m.manage_search_open()}
                        </Button>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 px-4 py-3 text-sm text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
        <span class="tabular-nums">
            {isSingular( total ) ? m.manage_search_count_one( { count: formatNumber( total ) } ) : m.manage_search_count_other( { count: formatNumber( total ) } )}
        </span>

        {#if pageCount > 1 && results}
            <nav class="flex items-center gap-2" aria-label={m.manage_search_pages()}>
                <Button size="xs" color="alternative" disabled={searching || results.page <= 1} onclick={() => search( results.page - 1 )}>
                    {m.manage_search_previous()}
                </Button>

                <span class="tabular-nums">
                    {m.manage_search_page( { page: formatNumber( results.page ), count: formatNumber( pageCount ) } )}
                </span>

                <Button size="xs" color="alternative" disabled={searching || results.page >= pageCount} onclick={() => search( results.page + 1 )}>
                    {m.manage_search_next()}
                </Button>
            </nav>
        {/if}
    </div>
</section>

<div class="mt-6 flex justify-end max-sm:flex-col">
    <Button color="alternative" onclick={signOut}>{m.manage_sign_out()}</Button>
</div>
