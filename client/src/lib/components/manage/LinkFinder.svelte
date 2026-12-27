<script lang="ts">
    /**
     * Search of the administrator, the first tab of their screen: every link of the instance, the most recent first
     * until another order is chosen, narrowed by a part of its slug or of its target address, or by its UUID, and by
     * its state, twenty a page. A state or an order applies as soon as it is chosen. The boxes of the rows select links
     * of the page for the actions that take several at once (see LinkBulkBar); a new search or page starts from an
     * empty selection. Opening a link reads it for its management with the administrator API key; a link the API
     * refuses, such as one waiting for the review of a report, says why on its own row. Each row also offers quick
     * actions (see LinkFinderRow), and the pages are numbered, the current one and its neighbours in view. The search
     * and its page stay in the session, so coming back from a link finds them again. Each search and each page adds an
     * entry to the history of the browser, with the search in the address, so its back and forward buttons move between
     * them. A page turned keeps the search that was sent, whatever the field holds since, and moves the reader to the top
     * of the results. An instance without any link says so and leads to the shortener, where a search that found nothing offers
     * every link.
     *
     * Its frame is hand-written: the Flowbite card always renders a `<div>`, and this one is a `<section>`.
     *
     * @author Claude
     */
    import { untrack } from "svelte";
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import PageFooter from "./PageFooter.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import { SvelteSet } from "svelte/reactivity";
    import LinkBulkBar from "./LinkBulkBar.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import { searchLinks } from "#lib/api/manage.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import LinkFinderRow from "./LinkFinderRow.svelte";
    import Select from "flowbite-svelte/Select.svelte";
    import { openAsAdmin } from "#lib/utils/manage.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { recordManage } from "#lib/utils/history.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { LINK_SORTS, LINK_STATE_FILTERS } from "#lib/config/manage.js";

    const titleId = $props.id();

    let query = $state( manager.query );
    let stateFilter = $state( manager.stateFilter );
    let sort = $state( manager.sort );
    let searching = $state( false );
    let opening = $state<string | null>( null );
    let error = $state<string | null>( null );
    let rowErrors = $state<Record<string, string>>( {} );
    let lastSearch = 0;

    const selected = new SvelteSet<string>();
    const results = $derived( manager.results );
    const isEmpty = $derived( !error && results !== null && results.items.length === 0 );
    const isNarrowed = $derived( manager.query !== "" || manager.stateFilter !== "" );

    const emptyText = $derived.by( () =>
    {
        if ( !isNarrowed )
        {
            return m.manage_search_none();
        }

        return manager.query === "" ? m.manage_search_empty() : m.manage_search_empty_query( { query: manager.query } );
    } );

    /**
     * Gives the search held by the fields.
     *
     * @author Claude
     */
    const typed = () => ( { query: query.trim(), state: stateFilter, sort } );

    /**
     * Gives the search the results in view answer.
     *
     * @author Claude
     */
    const applied = () => ( { query: manager.query, state: manager.stateFilter, sort: manager.sort } );

    /**
     * Asks the API for a page of links. Only the answer to the latest search counts: a state chosen while another one is
     * read must not end up above the links of the first. A page left empty by deletions gives way to the last one.
     *
     * @param pageNumber Page of results, from 1.
     * @param wanted Search to run, the one of the fields by default.
     * @param isRecorded Whether the search adds an entry to the history, which a move in the history does not.
     * @author Claude
     */
    const search = async ( pageNumber: number, wanted = typed(), isRecorded = true ): Promise<void> =>
    {
        const request = ++lastSearch;

        searching = true;
        manager.deletedSlug = null;
        error = null;
        rowErrors = {};

        const result = await searchLinks( manager.key, wanted.query, wanted.state, wanted.sort, pageNumber );

        if ( request !== lastSearch )
        {
            return;
        }

        const isPageGone = result.ok && result.data.items.length === 0 && result.data.total > 0 && pageNumber > 1;

        if ( isPageGone )
        {
            const lastPage = Math.ceil( result.data.total / result.data.pageSize );

            await search( Math.min( lastPage, pageNumber - 1 ), wanted, isRecorded );

            return;
        }

        searching = false;

        if ( result.ok )
        {
            selected.clear();
            manager.query = wanted.query;
            manager.stateFilter = wanted.state;
            manager.sort = wanted.sort;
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
     * Drops a link deleted from its row, then moves the focus to the results, since the row is gone. A page it left
     * empty gives way to the one before it, while other links match the search.
     *
     * @param link Link deleted.
     * @author Claude
     */
    const drop = async ( link: Link ): Promise<void> =>
    {
        manager.dropResult( link );
        selected.delete( link.id );

        const left = manager.results;

        if ( left !== null && left.items.length === 0 && left.total > 0 )
        {
            await search( Math.max( 1, left.page - 1 ), applied(), false );
            await recordManage( manager.searchEntry, null, true );
            manager.deletedSlug = link.slug;
        }

        await focusAfterUpdate( titleId );
    };

    /**
     * Reads the page again once links were deleted together.
     *
     * @author Claude
     */
    const reload = async (): Promise<void> =>
    {
        await search( manager.results?.page ?? 1, applied(), false );
        await recordManage( manager.searchEntry, null, true );
    };

    /**
     * Turns the page of the results in view, then moves the focus to their top.
     *
     * @param pageNumber Page chosen, from 1.
     * @author Claude
     */
    const turn = async ( pageNumber: number ): Promise<void> =>
    {
        await search( pageNumber, applied() );
        await focusAfterUpdate( titleId );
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
     * Drops the words and the state of a search that found nothing, then moves the focus to the results.
     *
     * @author Claude
     */
    const showAll = async (): Promise<void> =>
    {
        query = "";
        stateFilter = "";
        await search( 1 );
        await focusAfterUpdate( titleId );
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

        const result = await openAsAdmin( id );

        opening = null;

        if ( !result.ok )
        {
            rowErrors = { ...rowErrors, [ id ]: result.error === "network" ? m.common_error_network() : result.error.message };
        }
    };

    $effect( () =>
    {
        const entry = page.state.manage;

        untrack( () =>
        {
            const isSameSearch = entry?.query === manager.query && entry.state === manager.stateFilter
                && entry.sort === manager.sort && entry.page === manager.searchEntry.page;

            if ( entry === undefined || entry.link || isSameSearch || manager.role !== "admin" )
            {
                return;
            }

            query = entry.query;
            stateFilter = entry.state;
            sort = entry.sort;
            void search( entry.page, typed(), false );
        } );
    } );
</script>

<section
    class="mt-4 rounded-xl border border-zinc-200 bg-white shadow-xs dark:border-zinc-800 dark:bg-zinc-900"
    aria-labelledby={titleId}
>
    <form class="flex flex-wrap items-end gap-3 border-b border-zinc-200 p-4 dark:border-zinc-800" role="search" onsubmit={submit}>
        <div class="min-w-0 grow basis-64">
            <Label class="mb-1.5" for="manage-search">{m.manage_search_label()}</Label>

            <Input id="manage-search" type="search" placeholder={m.manage_search_placeholder()} bind:value={query} autocomplete="off" />
        </div>

        <div class="min-w-0 basis-48 max-[22.5rem]:basis-full max-sm:grow max-sm:basis-28">
            <Label class="mb-1.5" for="manage-state">{m.manage_filter_label()}</Label>

            <Select
                id="manage-state"
                items={LINK_STATE_FILTERS.map( ( { value, label } ) => ( { value, name: label() } ) )}
                placeholder=""
                bind:value={stateFilter}
                onchange={() => void search( 1 )}
            />
        </div>

        <div class="min-w-0 basis-48 max-[22.5rem]:basis-full max-sm:grow max-sm:basis-28">
            <Label class="mb-1.5" for="manage-sort">{m.manage_sort_label()}</Label>

            <Select
                id="manage-sort"
                items={LINK_SORTS.map( ( { value, label } ) => ( { value, name: label() } ) )}
                placeholder=""
                bind:value={sort}
                onchange={() => void search( 1 )}
            />
        </div>

        <Button class="gap-2 max-sm:w-full" type="submit" color="alternative">
            {#if searching}
                <Spinner class="me-1" size="4" color="gray" />
            {/if}

            {m.manage_search_submit()}
        </Button>
    </form>

    <Heading class="sr-only scroll-mt-24" tag="h2" id={titleId} tabindex={-1}>{m.manage_search_results()}</Heading>

    {#if results}
        <LinkBulkBar links={error ? [] : results.items} {selected} resultsId={titleId} ondeleted={reload} />
    {/if}

    {#if error}
        <P class="flex items-start gap-1.5 px-4 py-3 text-sm text-red-700 dark:text-red-400" role="alert">
            <Icon name="error" class="mt-0.5 size-3.5" />
            {error}
        </P>
    {/if}

    <P class="px-4 pt-6 wrap-anywhere text-zinc-600 empty:absolute empty:p-0 dark:text-zinc-400" role="status">
        {#if isEmpty}{emptyText}{/if}
    </P>

    {#if isEmpty}
        <div class="px-4 pt-3 pb-6">
            {#if isNarrowed}
                <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={() => void showAll()}>
                    {m.manage_search_all()}
                </Button>
            {:else}
                <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" href={resolve( "/shorten" )}>
                    {m.header_shorten()}
                </Button>
            {/if}
        </div>
    {:else if results && !error}
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-800">
            {#each results.items as link ( link.id )}
                <LinkFinderRow
                    {link}
                    selected={selected.has( link.id )}
                    opening={opening === link.id}
                    disabled={opening !== null}
                    error={rowErrors[ link.id ] ?? null}
                    onselect={( isSelected ) => ( isSelected ? selected.add( link.id ) : selected.delete( link.id ) )}
                    onopen={() => open( link.id )}
                    onchange={( changed ) => manager.updateResult( changed )}
                    ondelete={() => void drop( link )}
                />
            {/each}
        </ul>
    {/if}

    {#if results === null || results.total > 0}
        <PageFooter {results} disabled={searching} onturn={turn} />
    {/if}
</section>
