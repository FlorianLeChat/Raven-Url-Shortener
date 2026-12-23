import type { Page, Route } from "@playwright/test";
import { api, test, expect, LINK_ID, linkBody, fulfillError, instanceBody, serveStatistics } from "./fixtures.js";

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
    await expect( page.getByRole( "heading", { level: 1, name: "The whole flock. Run the instance" } ) ).toBeFocused();
};

/**
 * Answers the search of the links with the given links, and writes down its state filter.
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
        await route.fulfill( { json: { items: links, total: links.length, page: 1, pageSize: 20 } } );
    } );

test( "Lets the administrator review the reports and the trust requests, each decision asked once more", async ( { page } ) =>
{
    const decisions: unknown[] = [];
    let isListDown = true;
    let isRefused = true;
    const report = { ...waiting( "0001", "phishing", "The page copies the login form of my bank." ), email: "jane@example.org", source: "visitor" };
    const otherReport = {
        ...waiting( "0002", "harmless", "Google Safe Browsing suspects the target address: malware." ),
        email: null,
        source: "safe_browsing"
    };
    const request = waiting( "0003", "handbook", "My own documentation, linked from my website." );
    const review = async ( route: Route ) =>
    {
        const body = route.request().postDataJSON() as { status: string };
        const reviewed = [ report, otherReport, request ].find( ( { id } ) => route.request().url().endsWith( id ) );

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
    await page.route( api( "/v1/report?status=pending" ), async ( route ) =>
    {
        if ( isListDown )
        {
            await fulfillError( route, 500, "The server failed." );

            return;
        }

        await route.fulfill( { json: [ report, otherReport ] } );
    } );
    await page.route( api( "/v1/trust-request?status=pending" ), ( route ) => route.fulfill( { json: [ request ] } ) );
    await page.route( api( "/v1/report/*" ), review );
    await page.route( api( "/v1/trust-request/*" ), review );

    await signIn( page );
    await page.getByRole( "tab", { name: "To review" } ).click();
    await expect( page.getByRole( "alert" ).filter( { hasText: "The server failed." } ) ).toBeVisible();
    isListDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByRole( "tab", { name: "To review (3)" } ) ).toHaveAttribute( "aria-selected", "true" );

    await page.getByRole( "tab", { name: "Instance" } ).click();
    await page.getByRole( "button", { name: "Review them" } ).click();

    const reports = page.getByRole( "region", { name: "Reports" } );
    const requests = page.getByRole( "region", { name: "Trust requests" } );
    const row = reports.getByRole( "listitem" ).filter( { hasText: "phishing" } );
    const question = row.getByRole( "group", { name: "Accept this report and disable phishing for its visitors?" } );
    const disable = row.getByRole( "button", { name: "Disable the link" } );

    await expect( row.getByText( "The page copies the login form of my bank." ) ).toBeVisible();
    await expect( row.getByText( "The outcome goes to jane@example.org." ) ).toBeVisible();
    await expect( row.getByRole( "link", { name: "Open the target address (opens in a new tab)" } ) ).toHaveAttribute( "target", "_blank" );

    await expect( row.getByText( "Google Safe Browsing", { exact: true } ) ).toHaveCount( 0 );
    await expect( reports.getByRole( "listitem" ).filter( { hasText: "harmless" } ).getByText( "Google Safe Browsing", { exact: true } ) ).toBeVisible();

    await disable.click();
    await expect( question ).toBeFocused();
    await expect( question.getByRole( "button", { name: "Confirm the decision" } ) ).toBeInViewport( { ratio: 1 } );
    await expect( question.getByRole( "button", { name: "Cancel" } ) ).toBeInViewport( { ratio: 1 } );
    await question.getByRole( "button", { name: "Cancel" } ).click();
    await expect( disable ).toBeFocused();
    expect( decisions ).toEqual( [] );

    await disable.click();
    await question.getByRole( "button", { name: "Confirm the decision" } ).click();
    await expect( reports.getByText( "This report was already reviewed." ) ).toBeVisible();
    await expect( reports.getByRole( "heading", { name: "Reports" } ) ).toBeFocused();
    await disable.click();
    await question.getByRole( "button", { name: "Confirm the decision" } ).click();
    await expect( reports.getByText( "Report accepted: phishing is disabled." ) ).toBeVisible();
    await expect( row ).toHaveCount( 0 );
    await expect( page.getByRole( "tab", { name: "To review (2)" } ) ).toBeVisible();

    await expect( reports.getByRole( "link", { name: "Advisory provided by Google (opens in a new tab)" } ) ).toBeVisible();
    await reports.getByRole( "button", { name: "Keep and trust it" } ).click();
    await expect( reports.getByText( "Google will not check this link while it is trusted." ) ).toBeVisible();
    await reports.getByRole( "button", { name: "Confirm the decision" } ).click();
    await expect( reports.getByText( "No report is waiting. The nest is quiet." ) ).toBeVisible();

    await requests.getByRole( "button", { name: "Trust the link" } ).click();
    await requests.getByRole( "button", { name: "Confirm the decision" } ).click();
    await expect( requests.getByText( "Request accepted: handbook is now trusted." ) ).toBeVisible();
    await expect( page.getByRole( "tab", { name: "To review", exact: true } ) ).toBeVisible();

    expect( decisions ).toEqual( [
        { status: "accepted", trusted: false },
        { status: "accepted", trusted: false },
        { status: "rejected", trusted: true },
        { status: "accepted" }
    ] );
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

    await actions.getByRole( "button", { name: "Disable" } ).click();

    const question = page.getByRole( "group", { name: "Disable the selected links (2)? Their visitors will be told so." } );

    await expect( question ).toBeFocused();
    await question.getByRole( "button", { name: "Disable them" } ).click();
    await expect( page.getByText( "Links changed: 1 of 2." ) ).toBeVisible();
    await expect( page.getByText( "Refused for stubborn: This link is under review." ) ).toBeVisible();

    await page.getByRole( "checkbox", { name: "Select stubborn" } ).uncheck();
    await page.getByRole( "checkbox", { name: "Select closed" } ).check();
    await actions.getByRole( "button", { name: "Delete" } ).click();
    await page.getByRole( "button", { name: "Delete for good" } ).click();
    await expect( page.getByText( "Links deleted: 1 of 1." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Manage closed" } ) ).toHaveCount( 0 );

    expect( calls ).toEqual( [ "POST docs disable", "POST stubborn disable", "DELETE closed" ] );
} );

test( "Leads to each group of settings, takes back what is not saved and tests the mail server", async ( { page } ) =>
{
    const recipients: unknown[] = [];
    let isMailServerDown = true;
    let isInstanceDown = false;
    const smtp = { enabled: true, host: "smtp.example.com", port: 465, implicitTls: true, username: "raven@example.com", hasPassword: true };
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
    await expect( page.getByRole( "alert" ).filter( { hasText: "The server could not be reached" } ) ).toBeVisible();
    isInstanceDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();

    const webhooks = page.getByRole( "checkbox", { name: "Webhooks" } );

    await webhooks.press( "Space" );
    await expect( page.getByRole( "listitem" ).filter( { has: webhooks } ).getByText( "Saved." ) ).toBeVisible();

    await page.getByRole( "navigation", { name: "Go to a group of settings" } ).getByRole( "link", { name: "Mail server" } ).click();
    await expect( page.getByRole( "heading", { name: "Mail server" } ) ).toBeFocused();

    const port = page.getByRole( "spinbutton", { name: "Port", exact: true } );
    const save = page.getByRole( "button", { name: "Save the settings" } );
    const send = page.getByRole( "button", { name: "Send the test" } );

    await expect( save ).toBeDisabled();
    await port.fill( "587" );
    await expect( page.getByText( "Implicit TLS usually goes with port 465." ) ).toBeVisible();
    await expect( save ).toBeEnabled();
    await expect( send ).toBeDisabled();
    await expect( page.getByText( "Save the settings first: the test goes through the saved mail server." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Discard the changes" } ).click();
    await expect( port ).toHaveValue( "465" );
    await expect( save ).toBeDisabled();

    await expect( page.getByRole( "textbox", { name: "Address to write to" } ) ).toHaveValue( "raven@example.com" );
    await send.click();
    await expect( page.getByText( "The mail server refused the email." ) ).toBeVisible();
    await page.getByRole( "textbox", { name: "Address to write to" } ).fill( "jane@example.org" );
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

        const { safeBrowsing } = route.request().postDataJSON() as { safeBrowsing: { apiKey: string | null; blockWhenUnavailable: boolean } };

        bodies.push( safeBrowsing );

        if ( safeBrowsing.apiKey === null )
        {
            await fulfillError( route, 400, "The request is invalid.", { "safeBrowsing.apiKey": "Enter the Google API key to turn this check on." } );

            return;
        }

        const saved = { enabled: true, hasApiKey: true, blockWhenUnavailable: safeBrowsing.blockWhenUnavailable };

        await route.fulfill( { json: { ...instance, settings: { ...instance.settings, safeBrowsing: saved } } } );
    } );

    await signIn( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await page.getByRole( "navigation", { name: "Go to a group of settings" } ).getByRole( "link", { name: "Google Safe Browsing" } ).click();
    await expect( page.getByRole( "heading", { name: "Google Safe Browsing" } ) ).toBeFocused();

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

    await key.fill( "test-key" );
    await block.press( "Space" );
    await save.click();
    await expect( page.getByText( "One is saved and never shown again. Leave the field empty to keep it." ) ).toBeVisible();
    await expect( key ).toHaveValue( "" );
    await expect( block ).not.toBeChecked();
    expect( bodies ).toEqual( [
        { enabled: true, apiKey: null, blockWhenUnavailable: true },
        { enabled: true, apiKey: "test-key", blockWhenUnavailable: false }
    ] );
} );

test( "Keeps the name of the link above its tabs, fills its dates with the presets and tries its statistics again", async ( { page } ) =>
{
    const patches: { field: string; value: string }[] = [];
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
        await route.fulfill( { json: linkBody( { trustRequest: null } ) } );
    } );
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

    const name = page.getByRole( "heading", { level: 2, name: /\/redirect\/docs$/ } );

    await expect( page.getByRole( "img", { name: /^QR code for / } ) ).toBeVisible();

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

    await page.getByRole( "button", { name: "Share" } ).click();
    await expect( page.getByRole( "dialog", { name: "Share docs" } ).getByRole( "link", { name: "Bluesky" } ) ).toBeVisible();
    await page.keyboard.press( "Escape" );

    await expect( page.getByText( "The webhook and the MQTT broker of this link are changed through the API." ) ).toBeVisible();
    await page.getByRole( "button", { name: "1 week" } ).click();
    await page.getByLabel( "Expiry date", { exact: true } ).press( "Enter" );
    await expect.poll( () => patches.length ).toBe( 1 );
    expect( patches[ 0 ]?.field ).toBe( "expiresAt" );
    expect( Date.parse( patches[ 0 ]?.value ?? "" ) - Date.now() ).toBeGreaterThan( 6 * 86_400_000 );

    await page.getByRole( "spinbutton", { name: "Visit limit" } ).fill( "0" );
    await expect( page.getByText( "From 1 to 1,000,000." ) ).toBeVisible();
} );
