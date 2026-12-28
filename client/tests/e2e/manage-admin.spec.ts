import type { Page, Route, Locator } from "@playwright/test";
import {
    api,
    test,
    expect,
    LINK_ID,
    linkBody,
    pageBody,
    fulfillError,
    instanceBody,
    SAVED_SECRET,
    openSettings,
    serveStatistics
} from "./fixtures.js";

/**
 * Administrator key of the mocked instance.
 *
 * @author Claude
 */
const ADMIN_KEY = "admin-key-0000000000000000000000000000000=";

/**
 * Three links of the mocked instance: the first one, one an administrator disabled, and one the API refuses to change.
 *
 * @author Claude
 */
const LINKS = [
    linkBody(),
    linkBody( { id: "0193b6a0-0000-7000-8000-00000000bbbb", slug: "closed", enabled: false } ),
    linkBody( { id: "0193b6a0-0000-7000-8000-00000000cccc", slug: "stubborn" } )
];

/**
 * Report or trust request waiting for a review, as the API lists it.
 *
 * @param id Last digits of its UUID.
 * @param slug Slug of its link.
 * @param reason Reason typed by its author.
 * @author Claude
 */
const waiting = ( id: string, slug: string, reason: string ) => ( {
    id: `0193b6a0-0000-7000-8000-00000000${ id }`,
    reason,
    status: "pending",
    reviewedAt: null,
    createdAt: { date: "2026-12-11 10:00:00.000000", timezone: "UTC", timezone_type: 3 },
    link: linkBody( { id: `0193b6a0-0000-7000-9000-00000000${ id }`, slug } )
} );

/**
 * Chooses an action on the selected items, in the menu that holds them all on a phone.
 *
 * @param page Page of the test.
 * @param actions Group of the actions.
 * @param name Name of the action.
 * @author Claude
 */
const act = async ( page: Page, actions: Locator, name: string ): Promise<void> =>
{
    const menu = actions.getByRole( "button", { name: "Actions", exact: true } );

    if ( await menu.isVisible() )
    {
        await menu.click();
        await page.getByRole( "dialog", { name: /^Actions on the selected/ } ).getByRole( "button", { name } ).click();

        return;
    }

    await actions.getByRole( "button", { name } ).click();
};

/**
 * Signs in with the administrator key, which opens the list of the links.
 *
 * @param page Page of the test.
 * @author Claude
 */
const signIn = async ( page: Page ): Promise<void> =>
{
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "A bird's-eye view. Manage the instance" } ) ).toBeFocused();
};

/**
 * Answers the search of the links with the given links, each visited 12 times, and writes down its state filter.
 *
 * @param page Page of the test.
 * @param states List the state filters are written into.
 * @param links Links of the instance, read at each search.
 * @author Claude
 */
const serveSearch = ( page: Page, states: ( string | null )[] = [], links = LINKS ) =>
    page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        states.push( new URL( route.request().url() ).searchParams.get( "state" ) );
        await route.fulfill( { json: { items: links.map( ( link ) => ( { ...link, totalVisits: 12 } ) ), total: links.length, page: 1, pageSize: 20 } } );
    } );

test( "Lets the administrator review the reports and the trust requests, each decision asked once more", async ( { page } ) =>
{
    const decisions: unknown[] = [];
    let isListDown = true;
    let isRefused = true;
    const report = { ...waiting( "0001", "phishing", "The page copies the login form of my bank." ), email: "jane@example.org", suspectedUrl: "https://phishing.example.net/login", source: "visitor", totalVisits: 1284 };
    const otherReport = {
        ...waiting( "0002", "harmless", "Google Safe Browsing suspects the target address: malware." ),
        email: null,
        suspectedUrl: null,
        source: "safe_browsing"
    };
    const request = {
        ...waiting( "0003", "handbook", "My own documentation, linked from my website." ),
        requestedUrl: "https://docs.example.net/former"
    };
    const otherRequest = waiting( "0004", "wiki", "The wiki of my club." );
    const review = async ( route: Route ) =>
    {
        const body = route.request().postDataJSON() as { status: string };
        const reviewed = [ report, otherReport, request, otherRequest ].find( ( { id } ) => route.request().url().endsWith( id ) );

        decisions.push( body );

        if ( isRefused )
        {
            isRefused = false;
            await fulfillError( route, 409, "This report was already reviewed." );

            return;
        }

        await route.fulfill( { json: { ...reviewed, status: body.status } } );
    };

    await serveSearch( page );
    await serveStatistics( page );
    await page.route( `${ api( "/v1/report" ) }?*`, async ( route ) =>
    {
        if ( isListDown )
        {
            await fulfillError( route, 500, "The server failed." );

            return;
        }

        await route.fulfill( { json: pageBody( [ report, otherReport ] ) } );
    } );
    await page.route( `${ api( "/v1/trust-request" ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ request, otherRequest ] ) } ) );
    await page.route( api( "/v1/report/*" ), review );
    await page.route( api( "/v1/trust-request/*" ), review );

    await signIn( page );
    await page.getByRole( "tab", { name: "To review" } ).click();
    await expect( page.getByRole( "alert" ).filter( { hasText: "The server failed." } ) ).toBeVisible();
    isListDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByRole( "tab", { name: "To review (4)" } ) ).toHaveAttribute( "aria-selected", "true" );

    await page.getByRole( "tab", { name: "Statistics" } ).click();
    await page.getByRole( "button", { name: "Open the reviews" } ).click();

    const reports = page.getByRole( "region", { name: "Reports" } );
    const requests = page.getByRole( "region", { name: "Trust requests" } );
    const row = reports.getByRole( "listitem" ).filter( { hasText: "phishing" } );
    const requestRow = requests.getByRole( "listitem" ).filter( { hasText: "handbook" } );
    const question = row.getByRole( "group", { name: "Accept this report and disable phishing for its visitors?" } );
    const disable = row.getByRole( "button", { name: "Disable the link" } );

    await expect( row.getByText( "The page copies the login form of my bank." ) ).toBeVisible();
    await expect( row.getByText( "The outcome will be sent to jane@example.org." ) ).toBeVisible();
    await expect( row.getByRole( "link", { name: "Open the target address (opens in a new tab)" } ) ).toHaveAttribute( "target", "_blank" );

    await expect( requestRow.getByText( "https://docs.example.net/former" ) ).toBeVisible();
    await expect( requestRow.getByRole( "link", { name: "Open the address of the request (opens in a new tab)" } ) ).toBeVisible();
    await expect( requestRow.getByText( "Current address", { exact: true } ) ).toBeVisible();
    await expect( row.getByText( "https://phishing.example.net/login" ) ).toBeVisible();
    await expect( row.getByRole( "link", { name: "Open it anyway" } ) ).toHaveCount( 0 );
    await row.getByRole( "button", { name: "Open the reported address..." } ).click();

    const reportedLink = row.getByRole( "link", { name: "Open it anyway (opens in a new tab)" } );

    await expect( reportedLink ).toBeFocused();
    await expect( reportedLink ).toHaveAttribute( "href", "https://phishing.example.net/login" );
    await expect( reportedLink ).toHaveAccessibleDescription( /^It may lead to phishing or malware\./ );
    await expect( reports.getByText( "Current address (changed since the report)" ) ).toHaveCount( 1 );
    await expect( row.getByText( "Created on 6 Dec 2026, 10:00 · 1,284 visits", { exact: true } ) ).toBeVisible();

    await expect( row.getByText( "Still online", { exact: true } ) ).toBeVisible();
    await expect( row.getByText( "Google Safe Browsing", { exact: true } ) ).toHaveCount( 0 );
    await expect( reports.getByRole( "listitem" ).filter( { hasText: "harmless" } ).getByText( "Google Safe Browsing", { exact: true } ) ).toBeVisible();

    await page.route( api( "/v1/link/*/manage" ), ( route ) => fulfillError( route, 500, "The link cannot be read." ) );
    await row.getByRole( "button", { name: "Manage phishing" } ).click();
    await expect( row.getByRole( "status" ) ).toHaveText( "The link cannot be read." );

    await disable.click();
    await expect( question ).toBeFocused();
    await expect( question.getByRole( "button", { name: "Disable the link" } ) ).toBeInViewport( { ratio: 1 } );
    await expect( question.getByRole( "button", { name: "Cancel" } ) ).toBeInViewport( { ratio: 1 } );
    await question.getByRole( "button", { name: "Cancel" } ).click();
    await expect( disable ).toBeFocused();
    await disable.click();
    await expect( question ).toBeFocused();
    await page.keyboard.press( "Escape" );
    await expect( question ).toHaveCount( 0 );
    await expect( disable ).toBeFocused();
    expect( decisions ).toEqual( [] );

    await disable.click();
    await question.getByRole( "button", { name: "Disable the link" } ).click();
    await expect( reports.getByText( "This report was already reviewed." ) ).toBeVisible();
    await expect( reports.getByRole( "heading", { name: "Reports" } ) ).toBeFocused();
    await disable.click();
    await question.getByRole( "button", { name: "Disable the link" } ).click();
    await expect( reports.getByText( "Report accepted: phishing is disabled." ) ).toBeVisible();
    await expect( row ).toHaveCount( 0 );
    await expect( page.getByRole( "tab", { name: "To review (3)" } ) ).toBeVisible();

    await expect( reports.getByRole( "link", { name: "Advisory provided by Google (opens in a new tab)" } ) ).toBeVisible();
    await expect( reports.getByRole( "button", { name: "Keep and trust it" } ) ).toHaveCount( 0 );
    await reports.getByRole( "button", { name: "Keep the link" } ).click();
    await expect( reports.getByText( "Google will not check this address again for 30 days, unless it changes." ) ).toBeVisible();
    await reports.getByRole( "group" ).getByRole( "button", { name: "Keep the link" } ).click();
    await expect( reports.getByText( "No report is waiting. The nest is quiet." ) ).toBeVisible();

    await expect( requestRow.getByText( "The address changed since the request: you can only reject it." ) ).toBeVisible();
    await expect( requestRow.getByRole( "button", { name: "Trust the link" } ) ).toHaveCount( 0 );
    await requestRow.getByRole( "button", { name: "Reject the request" } ).click();
    await requestRow.getByRole( "group" ).getByRole( "button", { name: "Reject the request" } ).click();
    await expect( requestRow ).toHaveCount( 0 );

    await requests.getByRole( "button", { name: "Trust the link" } ).click();
    await requests.getByRole( "group" ).getByRole( "button", { name: "Trust the link" } ).click();
    await expect( requests.getByText( "Request accepted: wiki is now trusted." ) ).toBeVisible();
    await expect( page.getByRole( "tab", { name: "To review", exact: true } ) ).toBeVisible();

    expect( decisions ).toEqual( [
        { status: "accepted", trusted: false },
        { status: "accepted", trusted: false },
        { status: "rejected", trusted: false },
        { status: "rejected" },
        { status: "accepted" }
    ] );
} );

test( "Reads a long queue by page, brings the next reports up after a decision and leaves an emptied page", async ( { page } ) =>
{
    const queue = Array.from( { length: 22 }, ( _, index ) =>
    {
        const number = String( index + 1 ).padStart( 4, "0" );

        return { ...waiting( number, `report-${ number }`, "Spam." ), email: null, source: "visitor" };
    } );

    await serveSearch( page );
    await page.route( `${ api( "/v1/report" ) }?*`, async ( route ) =>
    {
        const pageNumber = Number( new URL( route.request().url() ).searchParams.get( "page" ) );

        await route.fulfill( { json: pageBody( queue, pageNumber ) } );
    } );
    await page.route( api( "/v1/report/*" ), async ( route ) =>
    {
        const index = queue.findIndex( ( { id } ) => route.request().url().endsWith( id ) );
        const [ reviewed ] = queue.splice( index, 1 );

        await route.fulfill( { json: { ...reviewed, status: "rejected" } } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "To review (22)" } ).click();

    const reports = page.getByRole( "region", { name: "Reports" } );
    const rows = reports.getByRole( "listitem" ).filter( { hasText: "report-" } );
    const keep = async ( slug: string ): Promise<void> =>
    {
        await rows.filter( { hasText: slug } ).getByRole( "button", { name: "Keep the link" } ).click();
        await reports.getByRole( "group", { name: `Reject this report and keep ${ slug }?` } ).getByRole( "button", { name: "Keep the link" } ).click();
        await expect( reports.getByText( `Report rejected: ${ slug } stays online.` ) ).toBeVisible();
    };

    await expect( rows ).toHaveCount( 20 );
    await keep( "report-0001" );
    await expect( rows.filter( { hasText: "report-0021" } ) ).toBeVisible();
    await expect( rows ).toHaveCount( 20 );

    await reports.getByRole( "button", { name: "2", exact: true } ).click();
    await expect( rows ).toHaveCount( 1 );
    await expect( reports.getByText( "Page 2 of 2" ) ).toBeVisible();
    await keep( "report-0022" );
    await expect( rows ).toHaveCount( 20 );
    await expect( reports.getByText( "Page 2 of 2" ) ).toHaveCount( 0 );
    await expect( page.getByRole( "tab", { name: "To review (20)" } ) ).toBeVisible();
} );

test( "Reviews several reports at once, then names those the API refused", async ( { page } ) =>
{
    const queue = [ "0001", "0002", "0003" ].map( ( number ) =>
        ( { ...waiting( number, `report-${ number }`, "Spam." ), email: null, source: "visitor" } ) );
    const decisions: unknown[] = [];

    await serveSearch( page );
    await page.route( `${ api( "/v1/report" ) }?*`, ( route ) => route.fulfill( { json: pageBody( queue ) } ) );
    await page.route( api( "/v1/report/*" ), async ( route ) =>
    {
        const index = queue.findIndex( ( { id } ) => route.request().url().endsWith( id ) );

        decisions.push( route.request().postDataJSON() );

        if ( queue[ index ].link.slug === "report-0002" )
        {
            await fulfillError( route, 409, "This report was already reviewed." );

            return;
        }

        const [ reviewed ] = queue.splice( index, 1 );

        await route.fulfill( { json: { ...reviewed, status: "accepted" } } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "To review (3)" } ).click();

    const reports = page.getByRole( "region", { name: "Reports" } );
    const actions = reports.getByRole( "group", { name: "Actions on the selected items" } );
    const question = reports.getByRole( "group", { name: "Accept the selected reports (2) and disable their links for visitors?" } );

    await reports.getByRole( "checkbox", { name: "Select the whole page" } ).check();
    await expect( actions.getByText( "Selected: 3" ) ).toBeVisible();
    await reports.getByRole( "checkbox", { name: "Select report-0003" } ).uncheck();
    await act( page, actions, "Disable them" );
    await expect( question ).toBeFocused();
    await question.getByRole( "button", { name: "Cancel" } ).click();
    await expect( actions.getByText( "Selected: 2" ) ).toBeVisible();
    expect( decisions ).toEqual( [] );

    await act( page, actions, "Disable them" );
    await question.getByRole( "button", { name: "Disable them" } ).click();
    await expect( reports.getByText( "Reports accepted and links disabled: 1 of 2." ) ).toBeVisible();
    await expect( reports.getByText( "Refused for report-0002: This report was already reviewed." ) ).toBeVisible();
    await expect( reports.getByRole( "heading", { name: "Reports" } ) ).toBeFocused();
    await expect( reports.getByText( "report-0001", { exact: true } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "tab", { name: "To review (2)" } ) ).toBeVisible();
    expect( decisions ).toEqual( [ { status: "accepted", trusted: false }, { status: "accepted", trusted: false } ] );
} );

test( "Filters the links by state, then enables, disables or deletes several of them at once", async ( { page } ) =>
{
    const calls: string[] = [];
    const links = [ ...LINKS ];
    const states: ( string | null )[] = [];

    await serveSearch( page, states, links );
    await page.route( ( url ) => url.href.startsWith( api( "/v1/link/" ) ), async ( route ) =>
    {
        const [ id, action ] = new URL( route.request().url() ).pathname.replace( "/v1/link/", "" ).split( "/" );
        const link = LINKS.find( ( candidate ) => candidate.id === id );

        calls.push( `${ route.request().method() } ${ link?.slug ?? "" } ${ action ?? "" }`.trim() );

        if ( link?.slug === "stubborn" )
        {
            await fulfillError( route, 403, "This link is under review." );

            return;
        }

        if ( route.request().method() === "DELETE" )
        {
            links.splice( links.findIndex( ( candidate ) => candidate.id === id ), 1 );
            await route.fulfill( { status: 204 } );

            return;
        }

        await route.fulfill( { json: { ...link, enabled: action === "enable" } } );
    } );

    await signIn( page );
    await page.getByRole( "combobox", { name: "State" } ).selectOption( "Under review" );
    await expect( page ).toHaveURL( /\/manage\?state=reported$/ );
    await expect.poll( () => states ).toEqual( [ "", "reported" ] );
    await page.goBack();
    await expect( page.getByRole( "combobox", { name: "State" } ) ).toHaveValue( "" );

    const all = page.getByRole( "checkbox", { name: "Select the whole page" } );
    const actions = page.getByRole( "group", { name: "Actions on the selected links" } );

    await expect( actions ).toHaveCount( 0 );
    await all.check();
    await expect( actions.getByText( "Selected: 3" ) ).toBeVisible();
    await page.getByRole( "checkbox", { name: "Select closed" } ).uncheck();
    await expect( actions.getByText( "Selected: 2" ) ).toBeVisible();

    await act( page, actions, "Disable" );

    const question = page.getByRole( "group", { name: /^Disable the selected links/ } );

    await expect( question ).toBeFocused();
    await question.getByRole( "button", { name: "Disable them" } ).click();
    await expect( page.getByText( "Links disabled: 1 of 2." ) ).toBeVisible();
    await expect( page.getByText( "Refused for stubborn: This link is under review." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Enable them again" } ).click();
    await expect( page.getByText( "Links enabled: 1 of 1." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Enable them again" } ) ).toHaveCount( 0 );

    await page.getByRole( "checkbox", { name: "Select stubborn" } ).uncheck();
    await page.getByRole( "checkbox", { name: "Select closed" } ).check();
    await act( page, actions, "Disable" );
    await question.getByRole( "button", { name: "Disable them" } ).click();
    await expect( page.getByText( "Links disabled: 1 of 1." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Enable them again" } ) ).toHaveCount( 0 );

    await page.getByRole( "checkbox", { name: "Select closed" } ).check();
    await act( page, actions, "Delete" );
    await page.getByRole( "button", { name: "Delete for good" } ).click();
    await expect( page.getByText( "Links deleted: 1 of 1." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Manage closed" } ) ).toHaveCount( 0 );

    expect( calls ).toEqual( [ "POST docs disable", "POST stubborn disable", "POST docs enable", "POST closed disable", "DELETE closed" ] );
} );

test( "Leads to each group of settings, takes back what is not saved and tests the mail server", async ( { page } ) =>
{
    const recipients: unknown[] = [];
    let isMailServerDown = true;
    let isInstanceDown = false;
    const smtp = { enabled: true, host: "smtp.example.com", port: 465, tls: "implicit", username: "raven@example.com", hasPassword: true };
    const instance = instanceBody( {}, { admin: true } );

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( isInstanceDown )
        {
            await route.abort();

            return;
        }

        await route.fulfill( { json: { ...instance, settings: { ...instance.settings, smtp } } } );
    } );
    await page.route( api( "/v1/instance/test-email" ), async ( route ) =>
    {
        recipients.push( route.request().postDataJSON() );

        if ( isMailServerDown )
        {
            isMailServerDown = false;
            await fulfillError( route, 502, "The mail server refused the email." );

            return;
        }

        await route.fulfill( { status: 204 } );
    } );

    await signIn( page );
    isInstanceDown = true;
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByRole( "alert" ).filter( { hasText: "The server does not answer." } ) ).toBeVisible();
    isInstanceDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();

    await openSettings( page, "Mail and notifications" );
    await expect( page.getByRole( "heading", { name: "Mail and notifications" } ) ).toBeFocused();

    const port = page.getByRole( "spinbutton", { name: "Port", exact: true } );
    const save = page.getByRole( "button", { name: "Save the settings" } );
    const send = page.getByRole( "button", { name: "Send the test" } );

    await expect( save ).toBeDisabled();
    await expect( page.getByText( "No changes to save." ) ).toBeVisible();
    await openSettings( page, "Features" );
    await expect( save ).toBeHidden();
    await openSettings( page, "Mail and notifications" );
    await port.fill( "70000" );
    await expect( port ).not.toHaveAttribute( "aria-invalid", "true" );
    await port.blur();
    await expect( port ).toHaveAccessibleDescription( "Enter a whole number from 1 to 65,535." );
    await openSettings( page, "Protection" );
    await save.click();
    await expect( port ).toBeFocused();
    await expect( page.getByText( "Fix the fields in red, then try again." ) ).toBeVisible();
    await port.fill( "587" );
    await expect( port ).toHaveAttribute( "aria-invalid", "false" );
    await expect( page.getByText( "Fix the fields in red, then try again." ) ).toHaveCount( 0 );
    await expect( page.getByText( "Implicit TLS usually goes with port 465." ) ).toBeVisible();
    await expect( save ).toBeEnabled();
    await expect( send ).toBeDisabled();
    await expect( page.getByText( "Save the settings first." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Discard" } ).click();
    await expect( port ).toHaveValue( "465" );
    await page.getByRole( "button", { name: "Undo" } ).click();
    await expect( port ).toHaveValue( "587" );
    await expect( page.getByText( "Not saved yet: Mail and notifications." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Discard" } ).click();
    await expect( port ).toHaveValue( "465" );
    await expect( save ).toBeDisabled();

    await expect( page.getByRole( "textbox", { name: "Recipient address" } ) ).toHaveValue( "raven@example.com" );
    await send.click();
    await expect( page.getByText( "The mail server refused the email." ) ).toBeVisible();
    await page.getByRole( "textbox", { name: "Recipient address" } ).fill( "jane@example.org" );
    await send.click();
    await expect( page.getByText( "Sent: the mail server accepted the email." ) ).toBeVisible();
    expect( recipients ).toEqual( [ { email: "raven@example.com" }, { email: "jane@example.org" } ] );
} );

test( "Turns Google Safe Browsing on with its key, once the key is given", async ( { page } ) =>
{
    const bodies: unknown[] = [];
    const instance = instanceBody( {}, { admin: true } );

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() !== "PATCH" )
        {
            await route.fulfill( { json: instance } );

            return;
        }

        const { safeBrowsing } = route.request().postDataJSON() as {
            safeBrowsing: { apiKey: string | null; checksPerClient: number; blockWhenUnavailable: boolean };
        };

        bodies.push( safeBrowsing );

        if ( safeBrowsing.apiKey === null )
        {
            await fulfillError( route, 400, "The request is invalid.", { "safeBrowsing.apiKey": "Enter the Google API key to turn this check on." } );

            return;
        }

        const { checksPerClient, blockWhenUnavailable } = safeBrowsing;
        const saved = { enabled: true, hasApiKey: true, blockWhenUnavailable, checksPerClient };

        await route.fulfill( { json: { ...instance, settings: { ...instance.settings, safeBrowsing: saved } } } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await openSettings( page, "Protection" );
    await expect( page.getByRole( "heading", { name: "Protection" } ) ).toBeFocused();

    const key = page.getByRole( "textbox", { name: "Google API key" } );
    const block = page.getByRole( "checkbox", { name: "Refuse an address when Google cannot check it" } );
    const save = page.getByRole( "button", { name: "Save the settings" } );

    await expect( key ).toBeHidden();
    await page.getByRole( "checkbox", { name: "Google Safe Browsing" } ).press( "Space" );
    await expect( page.getByRole( "link", { name: "How to get a key (opens in a new tab)" } ) ).toBeVisible();
    await expect( block ).toBeChecked();
    await save.click();
    await expect( page.getByText( "Enter the Google API key to turn this check on." ) ).toBeVisible();
    await expect( key ).toBeFocused();
    await expect( key ).not.toHaveAttribute( "placeholder" );

    await key.fill( "test-key" );
    await page.getByRole( "spinbutton", { name: "Google checks per visitor" } ).fill( "50" );
    await block.press( "Space" );
    await save.click();
    await expect( page.getByText( "Already saved. Leave empty to keep it." ) ).toBeVisible();
    await expect( key ).toHaveValue( "" );
    await expect( key ).toHaveAttribute( "placeholder", SAVED_SECRET );
    await expect( block ).not.toBeChecked();
    expect( bodies ).toEqual( [
        { enabled: true, apiKey: null, blockWhenUnavailable: true, checksPerClient: 200 },
        { enabled: true, apiKey: "test-key", blockWhenUnavailable: false, checksPerClient: 50 }
    ] );

    await page.getByRole( "button", { name: "Remove", exact: true } ).click();
    await expect( key ).not.toHaveAttribute( "placeholder" );
    await page.getByRole( "button", { name: "Keep", exact: true } ).click();
    await expect( key ).toHaveAttribute( "placeholder", SAVED_SECRET );
} );

test( "Restores the defaults of a row, of a section and of the whole instance, each to be saved, and opens the features at once", async ( { page } ) =>
{
    const bodies: Record<string, unknown>[] = [];
    const instance = instanceBody( { webhooks: false }, { admin: true } );
    const smtp = { enabled: true, host: "smtp.example.com", port: 465, tls: "implicit", username: "raven@example.com", hasPassword: true };
    const trustRequests = { delayDays: 7, retentionDays: 365 };
    let areFeaturesDown = true;

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        const isUpdate = route.request().method() === "PATCH";

        if ( isUpdate && areFeaturesDown )
        {
            areFeaturesDown = false;
            await fulfillError( route, 500, "The features could not be saved." );

            return;
        }

        if ( isUpdate )
        {
            bodies.push( route.request().postDataJSON() as Record<string, unknown> );
            await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );

            return;
        }

        await route.fulfill( { json: { ...instance, settings: { ...instance.settings, smtp, trustRequests } } } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();

    const openFeatures = page.getByRole( "button", { name: "Turn every feature on" } );
    const question = page.getByRole( "group", { name: /^Turn every feature on, for every visitor, at once\?/ } );
    const confirmFeatures = question.getByRole( "button", { name: "Turn every feature on" } );
    const changes = page.getByRole( "status" ).filter( { hasText: "Defaults restored." } );
    const undo = page.getByRole( "button", { name: "Undo" } );
    const save = page.getByRole( "button", { name: "Save the settings" } );

    await openFeatures.click();
    await expect( question ).toBeFocused();
    expect( bodies ).toEqual( [] );
    await confirmFeatures.click();
    await expect( page.getByText( "The features could not be saved." ) ).toBeVisible();
    await openFeatures.click();
    await confirmFeatures.click();
    await expect( page.getByText( "Every feature is turned on again." ) ).toBeVisible();
    await expect( openFeatures ).toHaveCount( 0 );
    await expect( page.getByRole( "checkbox", { name: "Webhooks" } ) ).toBeChecked();
    expect( bodies ).toEqual( [ { linkCreation: true, webhooks: true, mqtt: true, expiration: true } ] );

    await openSettings( page, "Reports" );
    const delay = page.getByRole( "spinbutton", { name: "Days between two requests" } );
    const restoreTrust = page.getByRole( "button", { name: "Restore the defaults: Trust requests" } );

    await expect( page.getByRole( "button", { name: "Restore the defaults: Report thresholds" } ) ).toHaveCount( 0 );
    await expect( delay ).toHaveValue( "7" );
    await restoreTrust.click();
    await expect( delay ).toHaveValue( "30" );
    await expect( changes ).toHaveText( /Defaults restored\. Save to apply them\./ );
    await expect( changes ).toBeFocused();
    await expect( restoreTrust ).toHaveCount( 0 );
    await undo.click();
    await expect( delay ).toHaveValue( "7" );
    await expect( save ).toBeDisabled();

    await delay.fill( "7" );
    await openSettings( page, "Mail and notifications" );
    await expect( page.getByRole( "button", { name: "Restore the defaults: Mail server" } ) ).toBeVisible();

    const restoreMail = page.getByRole( "button", { name: "Restore this section: Mail and notifications" } );
    const band = await page.getByRole( "heading", { level: 3, name: "Mail and notifications" } ).boundingBox();
    const restoreBox = await restoreMail.boundingBox();

    expect( restoreBox?.y ).toBeLessThan( ( band?.y ?? 0 ) + ( band?.height ?? 0 ) );
    await restoreMail.click();
    await expect( page.getByText( "Defaults restored. Saving will also delete saved keys or passwords." ) ).toBeVisible();
    await expect( page.getByRole( "checkbox", { name: "Mail server" } ) ).not.toBeChecked();
    await openSettings( page, "Site" );
    await page.getByRole( "textbox", { name: "Publisher" } ).fill( "Nest Association" );
    await page.getByRole( "button", { name: "Undo the defaults" } ).click();
    await expect( page.getByRole( "textbox", { name: "Publisher" } ) ).toHaveValue( "Nest Association" );
    await openSettings( page, "Mail and notifications" );
    await expect( page.getByRole( "textbox", { name: "Password" } ) ).toHaveAttribute( "placeholder", SAVED_SECRET );

    await page.getByRole( "button", { name: "Restore all the defaults" } ).click();
    await expect( page.getByRole( "button", { name: "Restore all the defaults" } ) ).toHaveCount( 0 );
    expect( bodies ).toHaveLength( 1 );
    await save.click();
    await expect( page.getByRole( "group", { name: "Save and delete this for good?" } ) ).toHaveAccessibleDescription( "Saved keys or passwords will be deleted at once." );
    await page.getByRole( "button", { name: "Save and delete" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();
    expect( bodies[ 1 ] ).toMatchObject( {
        smtp: { enabled: false, host: "", port: 587, tls: "explicit", username: "", password: "" },
        legal: { publisher: "", country: "" },
        frontendUrl: "",
        rateLimits: { enabled: true },
        operatorMqtt: { password: null },
        trustRequests: { delayDays: 30, retentionDays: 365 }
    } );
} );

test( "Picks the tools of the AI assistants, those of the administrator closed at first, and the links they create without a check", async ( { page } ) =>
{
    const bodies: Record<string, unknown>[] = [];

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() === "PATCH" )
        {
            bodies.push( route.request().postDataJSON() as Record<string, unknown> );
        }

        await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await openSettings( page, "Protection" );

    const links = page.getByRole( "group", { name: "Link tools", exact: true } );
    const administration = page.getByRole( "group", { name: "Administration tools", exact: true } );
    const save = page.getByRole( "button", { name: "Save the settings" } );
    const captchaFree = page.getByRole( "checkbox", { name: "Create links without the anti-robot check" } );
    const dailyLinks = page.getByRole( "spinbutton", { name: "Links per day without the check" } );

    await expect( page.getByText( "Open tools: 22 of 36" ) ).toBeVisible();
    await expect( links ).toBeHidden();
    await page.getByRole( "button", { name: "Show the tools: AI assistants" } ).click();
    await expect( links.getByRole( "checkbox", { checked: true } ) ).toHaveCount( 22 );
    await expect( administration.getByRole( "checkbox" ) ).toHaveCount( 14 );
    await expect( administration.getByRole( "checkbox", { checked: true } ) ).toHaveCount( 0 );
    await expect( administration ).toHaveAccessibleDescription( /can hold a trap/ );

    await links.getByRole( "button", { name: "Untick all: Link tools, Create and change" } ).click();
    await expect( links.getByRole( "checkbox", { checked: true } ) ).toHaveCount( 13 );
    await links.getByRole( "button", { name: "Tick all: Link tools, Create and change" } ).click();
    await expect( links.getByRole( "checkbox", { checked: true } ) ).toHaveCount( 22 );
    await links.getByRole( "checkbox", { name: "Delete a link" } ).uncheck();
    await administration.getByRole( "checkbox", { name: "List the reports" } ).check();
    await expect( dailyLinks ).toHaveCount( 0 );
    await captchaFree.check();
    await dailyLinks.fill( "0" );
    await save.click();
    await expect( dailyLinks ).toBeFocused();
    expect( bodies ).toEqual( [] );

    await dailyLinks.fill( "50" );
    await expect( page.getByText( "Limits to check: 1." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Show the first one" } ).click();
    await expect( dailyLinks ).toBeFocused();
    await dailyLinks.fill( "5" );
    await expect( page.getByText( "Limits to check: 1." ) ).toHaveCount( 0 );
    await page.getByRole( "checkbox", { name: "Read only" } ).check();
    await expect( page.getByText( "Open tools: 9 of 36" ) ).toBeVisible();
    await expect( dailyLinks ).toHaveCount( 0 );
    await expect( captchaFree ).toBeDisabled();
    await expect( captchaFree ).not.toBeChecked();
    await expect( links.getByRole( "checkbox", { name: "Create a link" } ) ).toBeDisabled();
    await expect( links.getByRole( "checkbox", { name: "Create a link" } ) ).toBeChecked();
    await save.click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();
    expect( bodies[ 0 ].mcp ).toEqual( {
        enabled: true,
        tools: [
            "get_link",
            "inspect_link",
            "list_links",
            "get_link_statistics",
            "compare_statistics",
            "get_management_key",
            "get_qr_code",
            "check_slug",
            "create_link",
            "create_links",
            "update_link",
            "set_link_state",
            "request_trust",
            "report_link",
            "test_webhook",
            "test_mqtt",
            "rotate_key",
            "attach_link",
            "detach_link",
            "regenerate_slug",
            "regenerate_id",
            "list_reports"
        ],
        readOnly: true,
        captchaFree: false,
        dailyLinks: 5
    } );
} );

test( "Sets the sensitive settings to a security level, one group or all at once, and tells when their values are custom", async ( { page } ) =>
{
    const bodies: Record<string, unknown>[] = [];

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() === "PATCH" )
        {
            bodies.push( route.request().postDataJSON() as Record<string, unknown> );
        }

        await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await openSettings( page, "Protection" );

    const overall = page.getByRole( "group", { name: "Security level", exact: true } );
    const passwords = page.getByRole( "group", { name: "Security level: Link passwords" } );
    const tries = page.getByRole( "spinbutton", { name: "Wrong tries per visitor" } );

    await expect( overall.getByRole( "radio", { checked: true } ) ).toHaveCount( 0 );
    await expect( page.getByText( "Differs from Normal: Rate limits (off)." ) ).toBeVisible();
    await expect( page.getByText( "Custom values" ) ).toHaveCount( 0 );
    await expect( passwords.getByRole( "radio", { name: "Normal" } ) ).toBeChecked();
    await expect( tries ).toBeHidden();
    await page.getByRole( "button", { name: "Show the values: Link passwords" } ).click();
    await page.getByRole( "button", { name: "Show the values: Address check" } ).click();

    await passwords.getByRole( "radio", { name: "Normal" } ).press( "ArrowRight" );
    await expect( passwords.getByRole( "radio", { name: "Hardened" } ) ).toBeChecked();
    await expect( tries ).toHaveValue( "5" );
    await tries.fill( "7" );
    await expect( passwords.getByRole( "radio", { checked: true } ) ).toHaveCount( 0 );
    await expect( page.getByText( "Custom values" ) ).toHaveCount( 1 );

    await overall.getByText( "Relaxed" ).click();
    await expect( page.getByRole( "textbox", { name: "Accepted HTTP codes" } ) ).toHaveValue( "200-299\n403\n429" );
    await expect( tries ).toHaveValue( "20" );
    await expect( page.getByText( "Level applied. Save to keep it." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Undo" } ).click();
    await expect( tries ).toHaveValue( "7" );
    await overall.getByText( "Hardened" ).click();
    await expect( page.getByRole( "checkbox", { name: "Rate limits" } ) ).toBeChecked();
    await expect( page.getByText( "Custom values" ) ).toHaveCount( 0 );
    await openSettings( page, "Links and keys" );
    await expect( page.getByRole( "group", { name: /^Security level: / } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "spinbutton", { name: "Validity, in months" } ) ).toHaveValue( "1" );
    await openSettings( page, "Reports" );
    await expect( page.getByRole( "group", { name: /^Security level: / } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "spinbutton", { name: "Pending reports that close a link" } ) ).toHaveValue( "2" );
    await openSettings( page, "Protection" );
    expect( bodies ).toEqual( [] );

    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();
    expect( bodies ).toHaveLength( 1 );
    expect( bodies[ 0 ] ).toMatchObject( {
        captcha: { enabled: true },
        safeBrowsing: { enabled: false, apiKey: null, checksPerClient: 100 },
        targetCheck: { enabled: true, acceptedStatuses: [ "200-299" ], maxRedirects: 0 },
        rateLimits: { enabled: true, readApi: 30, writeApi: 20, webhook: 30, passwordFailures: 5, linkPasswordFailures: 50 },
        linkQuotas: { perClient: 15, batchSize: 5 },
        randomSlugLength: 12,
        managementKeys: { validityMonths: 1, graceDays: 30 },
        reports: { lockingReports: 2, emailDays: 30, retentionDays: 365 }
    } );
} );

test( "Warns about a limit another one defeats, until they agree again, without preventing the save", async ( { page } ) =>
{
    const bodies: unknown[] = [];

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() === "PATCH" )
        {
            bodies.push( route.request().postDataJSON() );
        }

        await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await openSettings( page, "Protection" );
    await page.getByRole( "button", { name: "Show the values: Link limits" } ).click();

    const warnings = page.getByText( /(Lower|Higher) than "/ );
    const links = page.getByRole( "spinbutton", { name: "Links per visitor", exact: true } );
    const checks = page.getByRole( "spinbutton", { name: "Checks per visitor", exact: true } ).first();
    const text = "Lower than \"Links per visitor\" (80): the checks will run out before the links.";

    await expect( warnings ).toHaveCount( 0 );
    await links.fill( "80" );
    await expect( warnings ).toHaveText( [ text ] );
    await expect( checks ).toHaveAccessibleDescription( new RegExp( text.replace( /[()]/g, "\\$&" ) ) );
    await links.fill( "" );
    await expect( warnings ).toHaveCount( 0 );
    await links.fill( "5" );
    await expect( warnings ).toHaveCount( 2 );
    await links.fill( "80" );
    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();
    expect( bodies ).toHaveLength( 1 );
    expect( bodies[ 0 ] ).toMatchObject( { linkQuotas: { perClient: 80, checksPerClient: 60 } } );

    const overall = page.getByRole( "group", { name: "Security level", exact: true } );

    for ( const level of [ "Relaxed", "Normal", "Hardened" ] )
    {
        await overall.getByText( level ).click();
        await expect( warnings ).toHaveCount( 0 );
    }
} );

test( "Keeps the name of the link above its tabs, fills its dates with the presets and tries its statistics again", async ( { page } ) =>
{
    const patches: { field: string; value: string }[] = [];
    const slowAnswer = Promise.withResolvers<null>();
    let areStatisticsDown = true;

    await serveSearch( page );
    await page.route( api( `/v1/link/${ LINK_ID }/manage` ), ( route ) => route.fulfill( { json: linkBody( {
        trustRequest: null,
        options: { apiKeyExpiresAt: { date: "2099-01-01 10:00:00.000000", timezone: "UTC", timezone_type: 3 } }
    } ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }` ), async ( route ) =>
    {
        const patch = route.request().postDataJSON() as { field: string; value: string };

        patches.push( patch );
        await slowAnswer.promise;
        await route.fulfill( { json: linkBody( { trustRequest: null } ) } );
    } );
    await page.route( `${ api( `/v1/link/${ LINK_ID }/api-key/links` ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ linkBody() ] ) } ) );
    await serveStatistics( page );
    await page.route( ( url ) => url.pathname === `/v1/link/${ LINK_ID }/statistics`, async ( route ) =>
    {
        if ( areStatisticsDown )
        {
            areStatisticsDown = false;
            await fulfillError( route, 500, "The server failed." );

            return;
        }

        await route.fallback();
    } );

    await signIn( page );
    await page.getByRole( "button", { name: "Manage docs" } ).click();

    const name = page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } );

    await expect( page.getByRole( "img", { name: /^QR code for / } ) ).toBeVisible();
    await expect( page.getByText( "Not available" ) ).toBeVisible();
    areStatisticsDown = true;

    for ( const tab of [ "Statistics", "Settings" ] )
    {
        await page.getByRole( "tab", { name: tab } ).click();
        await expect( name ).toBeVisible();

        if ( tab === "Statistics" )
        {
            await expect( page.getByText( "The server failed." ) ).toBeVisible();
            await page.getByRole( "button", { name: "Try again" } ).click();
            await expect( page.getByText( "Busiest day" ) ).toBeVisible();
        }
    }

    await page.getByRole( "tab", { name: "Key", exact: true } ).click();
    await expect( page.getByRole( "button", { name: "Add: Webhook" } ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await page.getByRole( "button", { name: "1 week" } ).click();
    await page.getByLabel( "Expiry date", { exact: true } ).press( "Enter" );
    await expect.poll( () => patches.length ).toBe( 1 );
    expect( patches[ 0 ]?.field ).toBe( "expiresAt" );
    expect( Date.parse( patches[ 0 ]?.value ?? "" ) - Date.now() ).toBeGreaterThan( 6 * 86_400_000 );

    const visitLimit = page.getByRole( "spinbutton", { name: "Visit limit" } );

    await visitLimit.fill( "0" );
    slowAnswer.resolve( null );
    await expect( page.getByText( "Saved.", { exact: true } ) ).toBeVisible();
    await expect( visitLimit ).toBeFocused();
    await expect( visitLimit ).toHaveValue( "0" );
    await page.getByRole( "button", { name: "Save: Visit limit" } ).click();
    await expect( page.getByText( "Enter a whole number from 1 to 1,000,000." ) ).toBeVisible();
} );

test( "Saves the rules of the links with every group, and releases a slug at once", async ( { page } ) =>
{
    const saved: Record<string, unknown>[] = [];
    const released: unknown[] = [];

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() === "PATCH" )
        {
            saved.push( route.request().postDataJSON() as Record<string, unknown> );
        }

        await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );
    } );
    await page.route( api( "/v1/slug/release" ), async ( route ) =>
    {
        const body = route.request().postDataJSON() as { slug: string };

        released.push( body );

        if ( body.slug === "free" )
        {
            await fulfillError( route, 409, "No link gave up this ending: it is free, or a link uses it." );

            return;
        }

        await route.fulfill( { status: 204 } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByRole( "checkbox", { name: "Expiry dates" } ) ).toBeChecked();

    await openSettings( page, "Links and keys" );

    const slug = page.getByRole( "textbox", { name: "Ending to release" } );
    const release = page.getByRole( "button", { name: "Release", exact: true } );
    const question = ( ending: string ) => page.getByRole( "group", { name: `Release ${ ending }? Anyone can then use it for another address.` } );

    await release.click();
    await expect( slug ).toBeFocused();
    await expect( page.getByText( "Enter the ending to release." ) ).toBeVisible();
    await slug.fill( "free" );
    await release.click();
    await expect( question( "free" ) ).toBeFocused();
    await question( "free" ).getByRole( "button", { name: "Cancel" } ).click();
    await expect( slug ).toBeFocused();
    expect( released ).toEqual( [] );
    await release.click();
    await page.getByRole( "button", { name: "Release it" } ).click();
    await expect( page.getByText( "No link gave up this ending: it is free, or a link uses it." ) ).toBeVisible();
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );
    await slug.fill( "old-slug" );
    await release.click();
    await page.getByRole( "button", { name: "Release it" } ).click();
    await expect( page.getByText( "old-slug can be used again." ) ).toBeVisible();
    await expect( slug ).toHaveValue( "" );
    await expect( page.getByRole( "button", { name: "Save the settings" } ) ).toBeDisabled();

    await openSettings( page, "Protection" );
    await page.getByRole( "button", { name: "Show the values: Address check" } ).click();
    await page.getByRole( "button", { name: "Show the values: Link limits" } ).click();
    await page.getByRole( "button", { name: "Show the values: Link passwords" } ).click();
    await page.getByRole( "textbox", { name: "Accepted HTTP codes" } ).fill( "200-299\n403" );
    await page.getByRole( "textbox", { name: "Domains", exact: true } ).fill( "example.org" );
    await page.getByRole( "spinbutton", { name: "Links per visitor", exact: true } ).fill( "20" );
    await page.getByRole( "spinbutton", { name: "Addresses per submission" } ).fill( "15" );
    await page.getByRole( "spinbutton", { name: "Wrong tries per visitor" } ).fill( "4" );
    await page.getByRole( "spinbutton", { name: "Wrong tries for all visitors together" } ).fill( "40" );
    await page.getByRole( "spinbutton", { name: "Passwords checked a minute" } ).fill( "50" );

    await openSettings( page, "Links and keys" );
    await page.getByRole( "spinbutton", { name: "Shortest chosen ending" } ).fill( "3" );
    await page.getByRole( "spinbutton", { name: "Validity, in months" } ).fill( "6" );
    await page.getByRole( "spinbutton", { name: "Days kept" } ).fill( "90" );
    await page.getByRole( "spinbutton", { name: "Days without a visit" } ).fill( "180" );
    await page.getByRole( "spinbutton", { name: "Length of a random ending" } ).fill( "12" );
    await page.getByRole( "spinbutton", { name: "Longest time before expiry, in days" } ).fill( "60" );

    await openSettings( page, "Reports" );
    await page.getByRole( "spinbutton", { name: "Pending reports on a trusted link" } ).fill( "4" );
    await page.getByRole( "checkbox", { name: "Freeze a reported link for its creator" } ).uncheck();
    await page.getByRole( "spinbutton", { name: "Days a reviewed report is kept" } ).fill( "100" );
    await page.getByRole( "spinbutton", { name: "Days the reporter's email address is kept" } ).fill( "5" );
    await page.getByRole( "spinbutton", { name: "Days between two requests" } ).fill( "15" );
    await page.getByRole( "spinbutton", { name: "Days a reviewed request is kept" } ).fill( "200" );

    const search = page.getByRole( "searchbox", { name: "Find a setting" } );

    await search.fill( "raven has none" );
    await expect( page.getByText( "No setting matches \"raven has none\"." ) ).toBeVisible();
    await search.fill( "password" );
    await expect( page.getByRole( "heading", { name: "Mail server" } ) ).toBeVisible();
    await expect( page.getByRole( "heading", { name: "Personal data" } ) ).toBeHidden();
    await search.fill( "captcha" );
    await expect( page.getByRole( "checkbox", { name: "Anti-robot check" } ) ).toBeVisible();
    await search.fill( "mqtt" );
    await expect( page.getByRole( "checkbox", { name: "MQTT brokers" } ) ).toBeVisible();
    await search.fill( "retain" );
    await expect( page.getByRole( "checkbox", { name: "Mail server" } ) ).toBeHidden();
    await search.fill( "applicable law" );
    await expect( page.getByRole( "textbox", { name: "Address of the website" } ) ).toBeHidden();
    await expect( page.getByRole( "combobox", { name: "Applicable law" } ) ).toHaveValue( "FR" );
    await page.getByRole( "combobox", { name: "Applicable law" } ).selectOption( "Belgium" );
    await expect( page.getByRole( "textbox", { name: "Contact email address" } ) ).toHaveValue( "contact@raven.test" );
    await page.getByRole( "textbox", { name: "Publisher" } ).fill( "Nest Association" );

    const loss = page.getByRole( "group", { name: "Save and delete this for good?" } );

    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( loss ).toBeFocused();
    await expect( loss ).toHaveAccessibleDescription( /links not visited for 180 days, visits older than 90 days, reports reviewed over 100 days ago/ );
    await expect( page.getByRole( "button", { name: "Restore all the defaults" } ) ).toBeDisabled();
    await loss.getByRole( "button", { name: "Cancel" } ).click();
    expect( saved ).toEqual( [] );
    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await page.getByRole( "button", { name: "Save and delete" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();

    expect( released ).toEqual( [ { slug: "free" }, { slug: "old-slug" } ] );
    expect( saved ).toHaveLength( 1 );
    expect( saved[ 0 ] ).toMatchObject( {
        trustedDomains: [ "example.org" ],
        linkQuotas: { perClient: 20, perBlock: 100, batchSize: 15 },
        targetCheck: { enabled: true, acceptedStatuses: [ "200-299", "403" ], maxRedirects: 1 },
        customSlugs: { minLength: 3, maxLength: 50, reuse: false },
        managementKeys: { validityMonths: 6, graceDays: 30 },
        reports: { lockingReports: 3, trustedMax: 4, freezeLinks: false, emailDays: 5, retentionDays: 100 },
        randomSlugLength: 12,
        expirationDays: 60,
        rateLimits: { webhook: 60, passwordChecks: 50, passwordFailures: 4, linkPasswordFailures: 40 },
        trustRequests: { delayDays: 15, retentionDays: 200 },
        statistics: { retentionDays: 90, referrerHosts: 100 },
        unvisitedLinks: { enabled: true, days: 180 },
        legal: { publisher: "Nest Association", contact: "contact@raven.test", country: "BE", jurisdiction: "Paris" }
    } );
} );

test( "Leaves the logs to the administrator, until the GDPR locks the settings about the personal data", async ( { page } ) =>
{
    const saved: Record<string, unknown>[] = [];

    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() === "PATCH" )
        {
            saved.push( route.request().postDataJSON() as Record<string, unknown> );
        }

        await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );
    } );
    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await openSettings( page, "Reports" );

    const reportDays = page.getByRole( "spinbutton", { name: "Days a reviewed report is kept" } );

    await reportDays.fill( "730" );
    await openSettings( page, "Site" );

    const addresses = page.getByRole( "checkbox", { name: "Whole IP addresses in the logs" } );
    const masking = page.getByRole( "group", { name: "Masking of the logs" } );
    const gdpr = page.getByRole( "checkbox", { name: "GDPR compliant" } );

    await masking.getByRole( "radio", { name: "None" } ).check();
    await expect( addresses ).toBeChecked();
    await expect( addresses ).toBeDisabled();
    await gdpr.check();
    await expect( addresses ).not.toBeChecked();
    await expect( masking.getByRole( "radio", { name: "Full" } ) ).toBeChecked();
    await expect( masking.getByRole( "radio", { name: "None" } ) ).toBeDisabled();
    await expect( page.getByText( "Locked by the GDPR." ) ).toBeVisible();
    await expect( page.getByText( /^Also changed: .+\. To undo this, clear the box before you save\.$/ ) ).toBeVisible();
    await gdpr.uncheck();
    await expect( page.getByText( /^Also changed: / ) ).toHaveCount( 0 );
    await expect( masking.getByRole( "radio", { name: "None" } ) ).toBeChecked();
    await openSettings( page, "Reports" );
    await expect( reportDays ).toHaveValue( "730" );
    await openSettings( page, "Site" );
    await masking.getByRole( "radio", { name: "Partial" } ).check();
    await addresses.check();
    await gdpr.check();
    await page.getByRole( "checkbox", { name: "Data hosted in Europe" } ).check();
    await openSettings( page, "Reports" );
    await expect( reportDays ).toHaveValue( "365" );
    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();

    expect( saved ).toHaveLength( 1 );
    expect( saved[ 0 ] ).toMatchObject( {
        privacy: { hostedInEurope: true, gdpr: true, fullIpAddresses: false, logMasking: "full" },
        reports: { emailDays: 30, retentionDays: 365 }
    } );
} );

test( "Sorts the links by date or by visits, in the address and the history too", async ( { page } ) =>
{
    const sorts: ( string | null )[] = [];

    await page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        sorts.push( new URL( route.request().url() ).searchParams.get( "sort" ) );
        await route.fulfill( { json: pageBody( [ linkBody( { totalVisits: 1284 } ) ] ) } );
    } );
    await signIn( page );
    await expect( page.getByText( "Created on 6 Dec 2026, 10:00 · 1,284 visits" ) ).toBeVisible();

    const order = page.getByRole( "combobox", { name: "Sort by" } );

    await order.selectOption( "Most visited" );
    await expect( page ).toHaveURL( /\/manage\?sort=visits$/ );
    await order.selectOption( "Oldest first" );
    await expect( page ).toHaveURL( /\/manage\?sort=oldest$/ );
    await page.goBack();
    await expect( order ).toHaveValue( "visits" );
    await expect.poll( () => sorts ).toEqual( [ "", "visits", "oldest", "visits" ] );
} );

test( "Says beside the save button why the server refused the settings", async ( { page } ) =>
{
    await serveSearch( page );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( route.request().method() === "PATCH" )
        {
            await fulfillError( route, 503, "The server is overloaded." );

            return;
        }

        await route.fulfill( { json: instanceBody( {}, { admin: true } ) } );
    } );
    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await page.getByRole( "searchbox", { name: "Find a setting" } ).fill( "raven has none" );
    await expect( page.getByText( "No setting matches \"raven has none\"." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Save the settings" } ) ).toBeHidden();
    await page.getByRole( "searchbox", { name: "Find a setting" } ).fill( "" );
    await openSettings( page, "Links and keys" );
    await page.getByRole( "textbox", { name: "Words", exact: true } ).fill( "login" );
    await expect( page.getByRole( "tab", { name: "Settings has changes to save" } ) ).toBeVisible();
    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( page.getByText( "The server is overloaded." ) ).toBeInViewport();
    await expect( page.getByRole( "button", { name: "Save the settings" } ) ).toBeInViewport();
} );

test( "Offers every link again after a search that found nothing", async ( { page } ) =>
{
    await page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        const isEmpty = new URL( route.request().url() ).searchParams.get( "query" ) === "nothing";

        await route.fulfill( { json: pageBody( isEmpty ? [] : [ linkBody( { totalVisits: 0 } ) ] ) } );
    } );
    await signIn( page );
    await page.getByRole( "searchbox", { name: "Search the links" } ).fill( "nothing" );
    await page.getByRole( "button", { name: "Search", exact: true } ).click();
    await page.getByRole( "button", { name: "Show every link" } ).click();

    await expect( page.getByRole( "button", { name: "Manage docs" } ) ).toBeVisible();
    await expect( page.getByRole( "searchbox" ) ).toHaveValue( "" );
    await expect( page.getByRole( "heading", { name: "Links found" } ) ).toBeFocused();
} );

test( "Says that an instance without any link is empty and leads to the shortener", async ( { page } ) =>
{
    await serveSearch( page, [], [] );
    await signIn( page );
    await expect( page.getByRole( "status" ).filter( { hasText: "The nest is empty: this instance holds no link." } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Show every link" } ) ).toHaveCount( 0 );
    await page.getByRole( "main" ).getByRole( "link", { name: "Shorten links" } ).click();
    await expect( page ).toHaveURL( /\/shorten$/ );
} );
