import type { Route } from "@playwright/test";
import { api, test, expect, LINK_ID, linkBody, fulfillError, instanceBody, serveStatistics } from "./fixtures.js";

/**
 * Management key the creator of the mocked link signs in with.
 *
 * @author Claude
 */
const OWNER_KEY = "owner-key-0000000000000000000000000000000=";

/**
 * Management key a rotation issues, which replaces the key of the creator.
 *
 * @author Claude
 */
const NEW_KEY = "rotated-key-000000000000000000000000000000=";

/**
 * Administrator key of the mocked instance.
 *
 * @author Claude
 */
const ADMIN_KEY = "admin-key-0000000000000000000000000000000=";

/**
 * Key a request sends in its `Authorization` header.
 *
 * @param route Intercepted request.
 * @author Claude
 */
const keyOf = ( route: Route ): string => ( route.request().headers().authorization ?? "" ).replace( "Bearer ", "" );

/**
 * Date of the API a number of days from now, so the warnings that depend on the clock show whatever day the suite runs.
 *
 * @param days Days from now, negative in the past.
 * @author Claude
 */
const apiDate = ( days: number ) => ( {
    date: new Date( Date.now() + ( days * 86_400_000 ) ).toISOString().replace( "T", " " ).replace( "Z", "000" ),
    timezone: "UTC",
    timezone_type: 3
} );

test( "Lets the creator sign in with the management key, change and rotate the link, ask for trust, then delete it", async ( { page } ) =>
{
    const keys: string[] = [];
    const patches: unknown[] = [];
    const statisticsRequests: string[] = [];
    let link = linkBody( { trustRequest: null, options: { apiKeyExpiresAt: apiDate( 3 ) } } );

    await serveStatistics( page, statisticsRequests );

    await page.route( api( "/v1/link/docs/manage" ), async ( route ) =>
    {
        if ( keyOf( route ) !== OWNER_KEY )
        {
            await fulfillError( route, 403, "This key is not valid. Check it and try again." );

            return;
        }

        await route.fulfill( { json: link } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }` ), async ( route ) =>
    {
        keys.push( `${ route.request().method() } ${ keyOf( route ) }` );

        if ( route.request().method() === "DELETE" )
        {
            await route.fulfill( { status: 204 } );

            return;
        }

        const { field, value } = route.request().postDataJSON() as { field: string; value: string };

        patches.push( { field, value } );

        if ( field === "slug" )
        {
            await fulfillError( route, 400, "An error occurred during data validation.", { value: "This slug is already taken." } );

            return;
        }

        if ( field === "reminderEmail" )
        {
            link = linkBody( { trustRequest: null, url: link.url, options: {
                apiKeyExpiresAt: link.options.apiKeyExpiresAt,
                reminder: { email: value, confirmed: false }
            } } );
            await route.fulfill( { json: link } );

            return;
        }

        if ( field === "maxVisits" )
        {
            link = linkBody( { trustRequest: null, url: link.url, options: {
                apiKeyExpiresAt: link.options.apiKeyExpiresAt,
                reminder: link.options.reminder,
                maxVisits: Number( value )
            } } );
            await route.fulfill( { json: link } );

            return;
        }

        link = { ...link, url: value };
        await route.fulfill( { json: link } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/api-key/rotate` ), ( route ) =>
        route.fulfill( { json: linkBody( { url: link.url, options: { apiKey: NEW_KEY, apiKeyExpiresAt: apiDate( 90 ) } } ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/disable` ), async ( route ) =>
    {
        keys.push( `POST ${ keyOf( route ) }` );
        await route.fulfill( { json: linkBody( { url: link.url, enabled: false } ) } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/enable` ), ( route ) =>
        route.fulfill( { json: linkBody( { url: link.url } ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/trust-request` ), ( route ) => route.fulfill( { status: 201, json: {
        id: "0193b6a0-0000-7000-8000-00000000aaaa",
        reason: ( route.request().postDataJSON() as { reason: string } ).reason,
        status: "pending",
        reviewedAt: null,
        createdAt: { date: "2026-12-11 10:00:00.000000", timezone: "UTC", timezone_type: 3 }
    } } ) );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "Manage a link · Raven Url Shortener" );

    await page.getByLabel( "Short link" ).fill( "https://url.example.org/redirect/docs" );
    await page.getByLabel( "Management key of the link" ).fill( "wrong-key" );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByText( "This key is not valid. Check it and try again." ) ).toBeVisible();

    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByText( "Remember this link and its key on this device" ).click();
    await expect( page.getByText( "The key stays unencrypted in this browser until you forget it" ) ).toBeVisible();
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Under the wing. Manage this link" } ) ).toBeFocused();

    const rememberedLinks = page.getByRole( "region", { name: "Remembered on this device" } );

    await page.getByRole( "button", { name: "Forget the key" } ).click();
    await rememberedLinks.getByRole( "button", { name: "Open docs" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Under the wing. Manage this link" } ) ).toBeFocused();
    await expect( page.getByRole( "heading", { level: 2, name: /\/redirect\/docs$/ } ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage\?link=docs$/ );
    await expect( page.getByText( LINK_ID ) ).toBeVisible();
    await expect( page.getByText( "Management key expires", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( /^The management key expires on / ) ).toBeVisible();
    await expect( page.getByRole( "tab", { name: "Overview" } ) ).toHaveAttribute( "aria-selected", "true" );
    expect( statisticsRequests ).toEqual( [] );

    await page.getByRole( "tab", { name: "Statistics" } ).click();

    const statistics = page.getByRole( "region", { name: "Statistics", exact: true } );
    const chart = statistics.getByRole( "slider", { name: "Visits a day" } );

    await expect( statistics.getByText( "Busiest day" ) ).toBeVisible();
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 4 visits$/ );
    await expect( statistics.getByText( "Samsung Internet" ) ).toHaveCount( 0 );
    await expect( statistics.getByText( "Firefox" ) ).toBeVisible();
    await expect( statistics.getByText( "linkedin.com" ) ).toBeVisible();
    await chart.focus();
    await chart.press( "Home" );
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 0 visits$/ );
    await chart.press( "End" );
    await chart.press( "ArrowLeft" );
    await chart.press( "ArrowLeft" );
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 5 visits$/ );

    await statistics.getByText( "7 days" ).click();
    await expect( chart ).toHaveAttribute( "aria-valuemax", "6" );
    await statistics.getByRole( "button", { name: "Show the table" } ).click();
    await expect( statistics.getByRole( "row" ) ).toHaveCount( 8 );
    await statistics.getByRole( "button", { name: "Show the chart" } ).click();
    expect( statisticsRequests ).toEqual( [
        `/v1/link/${ LINK_ID }/statistics?days=30 ${ OWNER_KEY }`,
        `/v1/link/${ LINK_ID }/statistics?days=7 ${ OWNER_KEY }`
    ] );

    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByRole( "heading", { level: 2, name: "Settings of the link" } ) ).toBeVisible();

    const url = page.getByRole( "textbox", { name: "Target address" } );

    await url.fill( "https://www.example.org/new" );
    await url.press( "Enter" );
    await expect( page.getByText( "Saved." ) ).toBeVisible();

    const slug = page.getByRole( "textbox", { name: "Slug" } );

    await slug.fill( "taken" );
    await slug.press( "Enter" );
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );
    await expect( page.getByText( "This slug is already taken." ) ).toBeVisible();

    const reminder = page.getByRole( "textbox", { name: "Reminder email" } );

    await expect( page.getByText( "No reminder. Leave an address to be reminded a week before the management key expires, then again the day before." ) ).toBeVisible();
    await reminder.fill( "owner@example.org" );
    await reminder.press( "Enter" );
    await expect( page.getByRole( "button", { name: "Remove" } ) ).toBeVisible();

    const visitLimit = page.getByRole( "spinbutton", { name: "Visit limit" } );

    await visitLimit.fill( "250" );
    await visitLimit.press( "Enter" );
    await expect.poll( () => patches ).toEqual( [
        { field: "url", value: "https://www.example.org/new" },
        { field: "slug", value: "taken" },
        { field: "reminderEmail", value: "owner@example.org" },
        { field: "maxVisits", value: "250" }
    ] );

    await page.getByRole( "button", { name: "Replace the key" } ).click();
    await expect( page.getByText( "The new management key is shown only once." ) ).toBeVisible();
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    await expect( page.getByText( "Copy the new management key from the alert above: it is shown only once." ) ).toBeVisible();
    await expect( page.getByText( /^The management key expires on / ) ).toHaveCount( 0 );
    await page.getByRole( "tab", { name: "Statistics" } ).click();
    await expect.poll( () => statisticsRequests.at( -1 ) ).toBe( `/v1/link/${ LINK_ID }/statistics?days=30 ${ NEW_KEY }` );
    await page.getByRole( "tab", { name: "Settings" } ).click();

    await page.getByRole( "button", { name: "Disable", exact: true } ).click();
    await expect( page.getByText( "The link is disabled: enable it to change its settings." ) ).toBeVisible();
    await expect( page.getByText( "The link is disabled. Its visitors are told so." ) ).toBeVisible();
    await expect( url ).toBeDisabled();
    await page.getByRole( "button", { name: "Enable", exact: true } ).click();
    await expect( url ).toBeEnabled();

    await page.getByRole( "tab", { name: "Overview" } ).click();
    await expect( page.getByText( "https://www.example.org/new", { exact: true } ) ).toBeVisible();

    const reason = page.getByLabel( "Why should the administrator trust this link?" );

    await reason.fill( "My own documentation, linked from my website." );
    await page.getByRole( "button", { name: "Ask for trust" } ).click();
    await expect( page.getByText( "Pending" ) ).toBeVisible();
    await expect( page.getByText( "My own documentation, linked from my website." ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();

    await page.getByRole( "button", { name: "Delete", exact: true } ).click();
    await page.getByRole( "button", { name: "Cancel" } ).click();
    await page.getByRole( "button", { name: "Delete", exact: true } ).click();
    await page.getByRole( "button", { name: "Delete for good" } ).click();
    await expect( page.getByRole( "status" ).filter( { hasText: "Link deleted" } ) ).toHaveText( "Link deleted The link docs is deleted." );
    await expect( page.getByRole( "button", { name: "Open the link" } ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage$/ );
    await expect( rememberedLinks ).toHaveCount( 0 );
    expect( await page.evaluate( () => localStorage.getItem( "raven:remembered-links" ) ) ).toBeNull();
    expect( keys ).toEqual( [
        ...Array.from( { length: 4 }, () => `PATCH ${ OWNER_KEY }` ),
        `POST ${ NEW_KEY }`,
        `DELETE ${ NEW_KEY }`
    ] );
} );

test( "Offers the creator of a key expired within its grace period to replace it, then opens the link under review with the new key", async ( { page } ) =>
{
    const keys: string[] = [];

    await serveStatistics( page );
    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( {
        status: 403,
        headers: { "Access-Control-Expose-Headers": "X-RVN-Api-Key-Rotation-Deadline", "X-RVN-Api-Key-Rotation-Deadline": "2027-01-10T10:00:00+00:00" },
        json: { code: 403, message: "This management key has expired. Rotate it with \"POST /v1/link/{identifier}/api-key/rotate\" before 2027-01-10T10:00:00+00:00, or the link can no longer be managed." }
    } ) );
    await page.route( api( "/v1/link/docs/api-key/rotate" ), async ( route ) =>
    {
        keys.push( `POST ${ keyOf( route ) }` );
        await route.fulfill( { json: linkBody( { options: { apiKey: NEW_KEY, apiKeyExpiresAt: apiDate( 90 ) } } ) } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/manage` ), async ( route ) =>
    {
        keys.push( `GET ${ keyOf( route ) }` );
        await route.fulfill( { json: linkBody( { trustRequest: null, reported: true, options: { apiKeyExpiresAt: apiDate( 90 ) } } ) } );
    } );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByLabel( "Short link" ).fill( "docs" );
    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByText( "This management key has expired." ) ).toBeVisible();
    await expect( page.getByText( "api-key/rotate" ) ).toHaveCount( 0 );

    await page.getByRole( "button", { name: "Replace the key and open the link" } ).click();
    await expect( page.getByText( "The new management key is shown only once." ) ).toBeVisible();
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage\?link=docs$/ );
    await expect( page.getByText( /^The management key expires on / ) ).toHaveCount( 0 );
    expect( keys ).toEqual( [ `POST ${ OWNER_KEY }`, `GET ${ NEW_KEY }` ] );

    await expect( page.getByText( "Under review" ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByText( "The link is under review after a report: it accepts no change" ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Disable", exact: true } ) ).toBeDisabled();
} );

test( "Lets the administrator search every link, open one and come back to the results, with the browser history too", async ( { page } ) =>
{
    const searches: string[] = [];
    const statisticsRequests: string[] = [];
    const reported = linkBody( { id: "0193b6a0-0000-7000-8000-00000000bbbb", slug: "flagged", reported: true } );

    await serveStatistics( page, statisticsRequests );
    await page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        const params = new URL( route.request().url() ).searchParams;

        searches.push( `${ params.get( "query" ) }:${ params.get( "page" ) }:${ keyOf( route ) }` );
        await route.fulfill( { json: { items: [ linkBody(), reported ], total: 25, page: Number( params.get( "page" ) ), pageSize: 20 } } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/manage` ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null, options: {
        apiKeyExpiresAt: apiDate( 60 ),
        reminder: { email: "owner@example.org", confirmed: true }
    } } ) } ) );
    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null } ) } ) );
    await page.route( api( `/v1/link/${ reported.id }/manage` ), ( route ) => fulfillError( route, 403, "The specified shortcut link has been reported by one or more users." ) );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await expect( page.getByText( "Sent only to the API. It is never kept in this browser." ) ).toBeVisible();
    await expect( page.getByLabel( "Short link" ) ).toHaveCount( 0 );
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "The whole flock. Run the instance" } ) ).toBeFocused();
    await expect( page.getByRole( "tab", { name: "Links" } ) ).toHaveAttribute( "aria-selected", "true" );
    await expect( page.getByText( "25 links" ) ).toBeVisible();
    await expect( page.getByText( "Page 1 of 2" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Next" } ).click();
    await expect( page.getByText( "Page 2 of 2" ) ).toBeVisible();
    await page.getByRole( "searchbox", { name: "Search the links" } ).fill( "docs" );
    await page.getByRole( "button", { name: "Search", exact: true } ).click();
    await expect( page.getByText( "Page 1 of 2" ) ).toBeVisible();
    expect( searches ).toEqual( [ `:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }`, `docs:1:${ ADMIN_KEY }` ] );

    await page.getByRole( "button", { name: "Manage flagged" } ).click();
    await expect( page.getByText( "The specified shortcut link has been reported by one or more users." ) ).toBeVisible();

    const managed = page.getByText( "You manage this link with the administrator key. Every change applies at once." );
    const searchbox = page.getByRole( "searchbox", { name: "Search the links" } );

    await page.getByRole( "button", { name: "Manage docs" } ).click();
    await expect( managed ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByRole( "textbox", { name: "Reminder email" } ) ).toHaveValue( "owner@example.org" );
    await expect( page.getByText( "Confirmed: reminders go to this address a week before the management key expires, then again the day before." ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage\?q=docs&link=docs$/ );
    await page.goBack();
    await expect( searchbox ).toHaveValue( "docs" );
    await page.goForward();
    await expect( managed ).toBeVisible();
    await page.getByRole( "button", { name: "Back to the search" } ).click();
    await expect( searchbox ).toHaveValue( "docs" );
    await expect( page ).toHaveURL( /\/manage\?q=docs$/ );

    await page.goBack();
    await expect( searchbox ).toHaveValue( "" );
    await expect( page.getByText( "Page 2 of 2" ) ).toBeVisible();
    expect( searches ).toEqual( [ `:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }`, `docs:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }` ] );

    const instanceTab = page.getByRole( "tab", { name: "Instance" } );
    const instance = page.getByRole( "region", { name: "Instance statistics" } );

    await instanceTab.click();
    await expect( instance.getByText( "Reports: 1 · Trust: 2" ) ).toBeVisible();
    await expect( instance.getByRole( "slider", { name: "Links created a day" } ) ).toHaveAttribute( "aria-valuetext", / 0 links$/ );
    await instance.getByRole( "button", { name: "Manage docs" } ).click();
    await expect( managed ).toBeVisible();
    await page.getByRole( "button", { name: "Back to the search" } ).click();
    await expect( instanceTab ).toHaveAttribute( "aria-selected", "true" );
    await page.getByRole( "tab", { name: "Links" } ).click();
    await expect( page.getByText( "Page 2 of 2" ) ).toBeVisible();
    expect( searches ).toHaveLength( 4 );
    expect( statisticsRequests ).toContain( `/v1/statistics?days=30 ${ ADMIN_KEY }` );

    await page.getByRole( "button", { name: "Forget the key" } ).click();
    await expect( page.getByRole( "button", { name: "Open the link" } ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage$/ );

    await page.goto( "/manage?link=docs", { waitUntil: "networkidle" } );
    await expect( page.getByLabel( "Short link" ) ).toHaveValue( "docs" );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( managed ).toBeVisible();
    await page.goBack();
    await expect( searchbox ).toBeVisible();
} );

test( "Lets the administrator act on a link from its row, turn the pages by number and switch the features and the keys of the instance", async ( { page, context, browserName } ) =>
{
    const calls: string[] = [];
    const other = linkBody( { id: "0193b6a0-0000-7000-8000-00000000cccc", slug: "other" } );

    await page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        const pageNumber = Number( new URL( route.request().url() ).searchParams.get( "page" ) );

        calls.push( `search ${ pageNumber }` );
        await route.fulfill( { json: { items: [ linkBody(), other ], total: 45, page: pageNumber, pageSize: 20 } } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/disable` ), async ( route ) =>
    {
        calls.push( `disable ${ keyOf( route ) }` );
        await route.fulfill( { json: linkBody( { enabled: false } ) } );
    } );
    await page.route( api( `/v1/link/${ other.id }` ), async ( route ) =>
    {
        calls.push( `${ route.request().method() } ${ keyOf( route ) }` );
        await route.fulfill( { status: 204 } );
    } );
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        const body = route.request().postDataJSON() as Record<string, unknown> | null;
        const isSettings = body !== null && "frontendUrl" in body;

        calls.push( isSettings
            ? `PATCH settings ${ JSON.stringify( body.smtp ) } ${ JSON.stringify( body.mqttTlsPortsOnly ) }`
            : `${ route.request().method() } instance ${ JSON.stringify( body ) }` );

        if ( body?.mqtt === false )
        {
            await fulfillError( route, 500, "The API failed. Try again later." );

            return;
        }

        const features = isSettings ? {} : body as Record<string, boolean> | null;

        await route.fulfill( { json: instanceBody( features ?? {}, { admin: true } ) } );
    } );

    if ( browserName === "chromium" )
    {
        await context.grantPermissions( [ "clipboard-read", "clipboard-write" ] );
    }

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByText( "Page 1 of 3" ) ).toBeVisible();

    await page.getByRole( "navigation", { name: "Pages of results" } ).getByRole( "button", { name: "3", exact: true } ).click();
    await expect( page.getByText( "Page 3 of 3" ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Next" } ) ).toBeDisabled();

    await page.getByRole( "button", { name: "Actions for docs" } ).click();
    await expect( page.getByRole( "link", { name: "Open the target address" } ) ).toHaveAttribute( "target", "_blank" );
    await page.getByRole( "button", { name: "Disable the link" } ).click();
    await expect( page.getByText( "Link disabled." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Actions for other" } ).click();
    await page.getByRole( "button", { name: "Delete the link" } ).click();
    await expect( page.getByRole( "group", { name: "Delete other?" } ) ).toBeFocused();
    await page.getByRole( "button", { name: "Delete for good" } ).click();
    await expect( page.getByText( "The link other is deleted." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Manage other" } ) ).toHaveCount( 0 );
    await expect( page.getByText( "44 links" ) ).toBeVisible();

    if ( browserName === "chromium" )
    {
        await page.getByRole( "button", { name: "Actions for docs" } ).click();
        await page.getByRole( "button", { name: "Copy the short link" } ).click();
        await expect( page.getByText( "Copied", { exact: true } ) ).toBeVisible();
        expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toMatch( /\/redirect\/docs$/ );
    }

    await page.getByRole( "tab", { name: "Settings" } ).click();

    const webhooks = page.getByRole( "checkbox", { name: "Webhooks" } );
    const mqtt = page.getByRole( "checkbox", { name: "MQTT brokers" } );

    await expect( webhooks ).toBeChecked();
    await webhooks.press( "Space" );
    await expect( webhooks ).not.toBeChecked();
    await expect( mqtt ).toBeEnabled();
    await mqtt.press( "Space" );
    await expect( page.getByText( "The API failed. Try again later." ) ).toBeVisible();
    await expect( mqtt ).toBeChecked();

    const mailServer = page.getByRole( "checkbox", { name: "Mail server" } );

    await mailServer.press( "Space" );
    await page.getByRole( "textbox", { name: "SMTP host" } ).fill( "smtp.example.com" );
    await page.getByRole( "checkbox", { name: "Use implicit TLS (usually on port 465) instead of STARTTLS" } ).check();
    await page.getByRole( "textbox", { name: "Username" } ).fill( "raven@example.com" );
    await page.getByLabel( "Password", { exact: true } ).fill( "smtp-password" );

    const tlsPorts = page.getByRole( "checkbox", { name: "Accept link brokers on ports 8883 and 443 only" } );

    await expect( tlsPorts ).toBeChecked();
    await tlsPorts.uncheck();
    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();
    await expect( mailServer ).not.toBeChecked();

    const keyBody = ( overrides: Record<string, unknown> ) => ( {
        id: "0193b6a0-0000-7000-8000-00000000a001",
        name: "Administrator",
        key: null,
        capabilities: [ "admin" ],
        allowedOrigins: [],
        active: true,
        createdAt: apiDate( -30 ),
        expiresAt: null,
        revokedAt: null,
        current: false,
        ...overrides
    } );
    const monitoring = keyBody( { id: "0193b6a0-0000-7000-8000-00000000a002", name: "Monitoring", capabilities: [ "captcha_bypass" ] } );

    await page.route( api( "/v1/access-key" ), async ( route ) =>
    {
        if ( route.request().method() === "GET" )
        {
            calls.push( `list keys ${ keyOf( route ) }` );
            await route.fulfill( { json: [ keyBody( { current: true } ), monitoring ] } );

            return;
        }

        const body = route.request().postDataJSON() as Record<string, unknown>;

        calls.push( `create key ${ JSON.stringify( body ) }` );
        await route.fulfill( {
            status: 201,
            json: keyBody( { id: "0193b6a0-0000-7000-8000-00000000a003", name: body.name, capabilities: body.capabilities, key: "partner-secret-key" } )
        } );
    } );
    await page.route( api( `/v1/access-key/${ monitoring.id }` ), async ( route ) =>
    {
        const method = route.request().method();

        calls.push( `${ method } key ${ JSON.stringify( route.request().postDataJSON() ) }` );
        await route.fulfill( {
            json: method === "DELETE"
                ? { ...monitoring, active: false, revokedAt: apiDate( 0 ) }
                : { ...monitoring, capabilities: [ "captcha_bypass", "rate_limit_bypass" ] }
        } );
    } );

    await page.getByRole( "tab", { name: "Keys" } ).click();
    await expect( page.getByText( "In use" ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Change the key of Administrator" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Revoke the key of Administrator" } ) ).toHaveCount( 0 );

    await page.getByRole( "button", { name: "New key" } ).click();
    await expect( page.getByRole( "textbox", { name: "Holder" } ) ).toBeFocused();
    await page.getByRole( "textbox", { name: "Holder" } ).fill( "Partner" );
    await page.getByRole( "checkbox", { name: /^Trusted links/ } ).check();
    await page.getByRole( "button", { name: "Create the key" } ).click();
    await expect( page.getByText( "partner-secret-key" ) ).toBeVisible();
    await page.getByRole( "button", { name: "I saved it" } ).click();
    await expect( page.getByText( "partner-secret-key" ) ).toHaveCount( 0 );
    await expect( page.getByText( "Partner", { exact: true } ) ).toBeVisible();

    await page.getByRole( "button", { name: "Change the key of Monitoring" } ).click();
    await expect( page.getByRole( "checkbox", { name: /^No anti-robot check/ } ) ).toBeChecked();
    await page.getByRole( "checkbox", { name: /^No rate limit/ } ).check();
    await page.getByRole( "button", { name: "Save" } ).click();
    await expect( page.getByText( "Key saved." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Revoke the key of Monitoring" } ).click();
    await expect( page.getByRole( "group", { name: "Revoke the key of Monitoring?" } ) ).toBeFocused();
    await page.getByRole( "button", { name: "Revoke the key", exact: true } ).click();
    await expect( page.getByText( "Key revoked." ) ).toBeVisible();
    await expect( page.getByText( "Revoked", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Change the key of Monitoring" } ) ).toHaveCount( 0 );

    expect( calls ).toEqual( [
        "GET instance null",
        "search 1",
        "search 3",
        `disable ${ ADMIN_KEY }`,
        `DELETE ${ ADMIN_KEY }`,
        "GET instance null",
        "PATCH instance {\"webhooks\":false}",
        "PATCH instance {\"mqtt\":false}",
        "PATCH settings {\"enabled\":true,\"host\":\"smtp.example.com\",\"port\":587,\"implicitTls\":true,\"username\":\"raven@example.com\",\"password\":\"smtp-password\"} false",
        `list keys ${ ADMIN_KEY }`,
        "create key {\"name\":\"Partner\",\"capabilities\":[\"trusted_links\"],\"expiresAt\":\"\"}",
        "PATCH key {\"capabilities\":[\"captcha_bypass\",\"rate_limit_bypass\"],\"expiresAt\":\"\"}",
        "DELETE key null"
    ] );
} );
