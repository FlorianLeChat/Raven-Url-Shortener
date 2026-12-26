import { page } from "$app/state";
import { resolve } from "$app/paths";
import { goto } from "$app/navigation";
import { manager } from "#lib/state/manager.svelte.js";
import type { LinkSort, LinkStateFilter } from "#lib/api/types.js";
import { shortener, type Step } from "#lib/state/shortener.svelte.js";

const LINK_PARAMETER = "link";
const TAB_PARAMETER = "tab";
const SECTION_PARAMETER = "section";

/**
 * Screen of the management page kept in an entry of the history of the browser: the search of the administrator, the
 * state it is narrowed to, its order, its page, and whether a link is open. The key never goes into the history, and
 * the slug of the open link goes into the address only.
 *
 * @author Claude
 */
export type ManageEntry = { query: string; state: LinkStateFilter; sort: LinkSort; page: number; link: boolean };

/**
 * Screen a session of the management page opens on: every link, the most recent first.
 *
 * @author Claude
 */
export const FIRST_ENTRY: ManageEntry = { query: "", state: "", sort: "", page: 1, link: false };

/**
 * Writes a step of the shortener into the history, in the state of the entry only: the address stays `/shorten`,
 * since a step means nothing to a reader who shares or reloads it. The options get an entry of their own, so the back
 * button of the browser returns to the addresses, and the results take the place of the options, so it never offers
 * to send the same links a second time.
 *
 * @param step Step reached.
 * @param replace Whether the step replaces the current entry rather than adding one.
 * @author Claude
 */
const recordStep = ( step: Exclude<Step, "addresses">, replace: boolean ): void =>
{
    void goto( resolve( "/shorten" ), { state: { step }, shallow: true, replace } );
};

/**
 * Brings the entry of the shortener back to its first step, in place of the current entry.
 *
 * @author Claude
 */
const clearStep = (): void =>
{
    void goto( resolve( "/shorten" ), { state: {}, shallow: true, replace: true } );
};

/**
 * Builds the address of a screen of the management page: the search, the slug of the open link, the tab in view and,
 * on the settings, their section.
 *
 * @param entry Screen.
 * @param slug Slug of the open link, or `null` on the search.
 * @author Claude
 */
const manageAddress = ( entry: ManageEntry, slug: string | null ) =>
{
    const tab = manager.addressTab;
    const parameters = new URLSearchParams();

    if ( entry.query !== "" )
    {
        parameters.set( "q", entry.query );
    }

    if ( entry.state !== "" )
    {
        parameters.set( "state", entry.state );
    }

    if ( entry.sort !== "" )
    {
        parameters.set( "sort", entry.sort );
    }

    if ( entry.page > 1 )
    {
        parameters.set( "page", String( entry.page ) );
    }

    if ( slug !== null )
    {
        parameters.set( LINK_PARAMETER, slug );
    }

    if ( tab !== null )
    {
        parameters.set( TAB_PARAMETER, tab );
    }

    if ( manager.addressSection !== null )
    {
        parameters.set( SECTION_PARAMETER, manager.addressSection );
    }

    return parameters.size > 0 ? resolve( `/manage?${ parameters.toString() }` ) : resolve( "/manage" );
};

/**
 * Tells whether the address is the one of the management page. The back button changes it before the page gives way to
 * the next one, and an answer of the API that comes meanwhile must not write over the entry of that next page.
 *
 * @author Claude
 */
const isOnManage = (): boolean => window.location.pathname === resolve( "/manage" );

/**
 * Writes a screen of the management page into the history, with the search, the slug of the open link and the tab in
 * the address, so the address can be shared or reloaded: the page then asks for the key again.
 *
 * @param entry Screen reached.
 * @param slug Slug of the open link, or `null` on the search.
 * @param replace Whether the screen replaces the current entry rather than adding one.
 * @author Claude
 */
export const recordManage = ( entry: ManageEntry, slug: string | null, replace = false ): Promise<void> =>
    isOnManage() ? goto( manageAddress( entry, slug ), { state: { manage: entry }, shallow: true, replace } ) : Promise.resolve();

/**
 * Brings the address of the current entry in line with the tab in view and with the slug of the open link, which a
 * change may have replaced. A tab gets no entry of its own, so the back button leaves the screen rather than walking
 * back through its tabs. An entry written for another screen is left alone, since its own address is on the way.
 *
 * @param entry Current entry of the history.
 * @param slug Slug of the open link, or `null` on the search.
 * @author Claude
 */
export const alignManage = ( entry: ManageEntry | undefined, slug: string | null ): void =>
{
    const isCurrent = entry !== undefined && entry.link === ( slug !== null );

    if ( isCurrent && `${ window.location.pathname }${ window.location.search }` !== manageAddress( entry, slug ) )
    {
        void recordManage( entry, slug, true );
    }
};

/**
 * Brings the address of the management page back to the sign-in, in place of the current entry.
 *
 * @author Claude
 */
export const clearManage = (): Promise<void> =>
    isOnManage() ? goto( resolve( "/manage" ), { state: {}, shallow: true, replace: true } ) : Promise.resolve();

/**
 * Reads the link named in the address of the page. A shallow entry leaves `page.url` on the address the page opened
 * at, so the address is read from the browser: only call it in the browser.
 *
 * @returns The value of the `link` parameter, or `null` when the address names none.
 * @author Claude
 */
export const addressedLink = (): string | null =>
    new URL( window.location.href ).searchParams.get( LINK_PARAMETER );

/**
 * Opens the page on the tab named in its address. Only call it in the browser.
 *
 * @author Claude
 */
export const adoptAddressedTab = (): void =>
{
    const { searchParams } = new URL( window.location.href );
    const section = searchParams.get( SECTION_PARAMETER );

    manager.adoptTab( searchParams.get( TAB_PARAMETER ), searchParams.has( LINK_PARAMETER ), section );
};

/**
 * Moves from the addresses to the options when every address is valid, with an entry of its own.
 *
 * @author Claude
 */
export const continueToOptions = (): void =>
{
    if ( shortener.goToOptions() )
    {
        recordStep( "options", false );
    }
};

/**
 * Returns from the options to the addresses, as the back button of the browser does.
 *
 * @author Claude
 */
export const backToAddresses = (): void =>
{
    window.history.back();
};

/**
 * Writes the results in place of the options once the links are sent. A reader who went back meanwhile gets a new
 * entry instead, so the addresses they returned to stay in the history.
 *
 * @author Claude
 */
export const recordResults = (): void =>
{
    recordStep( "results", page.state.step === "options" );
};

/**
 * Starts a new submission, back on the addresses in place of the results.
 *
 * @author Claude
 */
export const startAgain = (): void =>
{
    shortener.reset();
    clearStep();
};

/**
 * Adopts the step the shortener kept when the page opens: a step past the addresses gets its entry above the one the
 * page opened with, so the back button returns to the addresses.
 *
 * @author Claude
 */
export const adoptStep = (): void =>
{
    if ( shortener.step !== "addresses" )
    {
        recordStep( shortener.step, false );
    }
};

/**
 * Leaves the results for a blank first step, once the reader confirmed it in the leave dialog: the entry of the
 * results was written again when they first moved away, so the history steps back over it.
 *
 * @author Claude
 */
const leaveResults = (): void =>
{
    shortener.reset();
    window.history.back();
};

/**
 * Shows the step of the entry the browser moved to, when the shortener can still show it: the options need valid
 * addresses and the results need links. A step it cannot show gives way to the addresses. Nothing moves while the
 * links are being sent. Leaving the results empties the shortener, so the back button opens a blank form rather
 * than the addresses and options of links already created. While secrets shown once are not saved, the results
 * stay: their entry is written again and the leave dialog asks the reader first.
 *
 * @param wanted Step of the entry.
 * @author Claude
 */
export const followStep = ( wanted: Step ): void =>
{
    if ( wanted === shortener.step || shortener.submitting )
    {
        return;
    }

    if ( shortener.step === "results" && shortener.hasUnsavedSecrets )
    {
        recordStep( "results", false );
        shortener.requestLeave( leaveResults );

        return;
    }

    if ( shortener.step === "results" )
    {
        shortener.reset();
    }

    const canShow = wanted === "addresses"
        || ( wanted === "options" ? shortener.canContinue : shortener.results.length > 0 );

    if ( canShow )
    {
        shortener.step = wanted;
    }
    else
    {
        clearStep();
    }
};

/**
 * Leaves the link the administrator opened for their search: the entry of the link sits above the one of the search,
 * so the history steps back to it, and an entry the page did not write gives way to the search in place.
 *
 * @param entry Current entry of the history.
 * @param search Search to show.
 * @author Claude
 */
export const leaveLink = ( entry: ManageEntry | undefined, search: ManageEntry ): void =>
{
    if ( entry?.link )
    {
        window.history.back();

        return;
    }

    void recordManage( search, null, true );
};
