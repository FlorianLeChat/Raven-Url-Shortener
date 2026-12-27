<script lang="ts">
    /**
     * Foot of a list read by page: how many links it holds, unless its title already counts its items, then the page in
     * view and the numbered pages when there is more than one. On a phone the pages take the whole width, 44px high,
     * and share it, with arrows in place of "Previous" and "Next", so five of them fit,
     * and wrap when a doubled text size makes them too wide. Flowbite gives the border of
     * its inactive pages no light colour, so the list sets one for every page. The count and the page are a status, so
     * a screen reader hears what a search or a page turn brought. A spinner follows the page while another one is read.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import type { Page } from "#lib/api/types.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import { formatNumber, isSingular } from "#lib/utils/format.js";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import PaginationNav from "flowbite-svelte/PaginationNav.svelte";

    /**
     * Classes of the list of pages, which reach its buttons since Flowbite takes none for them.
     *
     * @author Claude
     */
    const PAGES = [
        "max-sm:flex max-sm:flex-wrap max-sm:gap-y-1 max-sm:[&_button]:h-11 max-sm:[&_button]:w-full max-sm:[&_button]:min-w-11 max-sm:[&_button]:justify-center",
        "max-sm:[&_button]:px-1.5 max-sm:[&>li]:grow [&_button]:border-zinc-300 dark:[&_button]:border-zinc-700"
    ].join( " " );

    let { results, disabled, countsLinks = true, onturn }: {
        results: Page<unknown> | null;
        disabled: boolean;
        countsLinks?: boolean;
        onturn: ( page: number ) => Promise<void>;
    } = $props();

    let turning = $state( false );

    const total = $derived( results?.total ?? 0 );
    const pageCount = $derived( results ? Math.max( 1, Math.ceil( results.total / results.pageSize ) ) : 1 );

    /**
     * Opens another page, unless one is being read or it is the current one.
     *
     * @param pageNumber Page chosen, from 1.
     * @author Claude
     */
    const turnTo = async ( pageNumber: number ): Promise<void> =>
    {
        const isCurrentPage = pageNumber === results?.page;

        if ( !disabled && !isCurrentPage )
        {
            turning = true;
            await onturn( pageNumber );
            turning = false;
        }
    };
</script>

<div class="flex flex-wrap items-center justify-between gap-3 border-t border-zinc-200 px-4 py-3 text-sm text-zinc-600 dark:border-zinc-800 dark:text-zinc-400">
    <div class="contents" role="status">
        {#if countsLinks && results}
            <span class="tabular-nums">
                {isSingular( total ) ? m.common_link_count_one( { count: formatNumber( total ) } ) : m.common_link_count_other( { count: formatNumber( total ) } )}
            </span>
        {/if}

        {#if pageCount > 1 && results}
            <span class="inline-flex items-center gap-2 tabular-nums">
                {m.manage_search_page( { page: formatNumber( results.page ), count: formatNumber( pageCount ) } )}

                {#if turning}
                    <Spinner size="4" color="gray" />
                {/if}
            </span>
        {/if}
    </div>

    {#if pageCount > 1 && results}
        <div class="max-sm:w-full">
            <PaginationNav
                class={PAGES}
                currentPage={results.page}
                totalPages={pageCount}
                ariaLabel={m.manage_search_pages()}
                onPageChange={turnTo}
            >
                {#snippet prevContent()}
                    <Icon name="back" class="size-4 sm:hidden" />
                    <span class="max-sm:sr-only">{m.manage_search_previous()}</span>
                {/snippet}

                {#snippet nextContent()}
                    <Icon name="forward" class="size-4 sm:hidden" />
                    <span class="max-sm:sr-only">{m.manage_search_next()}</span>
                {/snippet}
            </PaginationNav>
        </div>
    {/if}
</div>
