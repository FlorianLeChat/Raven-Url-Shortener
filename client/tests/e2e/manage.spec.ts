import type { Route } from "@playwright/test";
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
    refuseUnsafeUrl,
    serveStatistics,
    UNSAFE_URL_MESSAGE
} from "./fixtures.js";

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

        if ( field === "url" && value.endsWith( "/login" ) )
        {
            await refuseUnsafeUrl( route );

            return;
        }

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
    await page.route( `${ api( `/v1/link/${ LINK_ID }/api-key/links` ) }?*`, ( route ) =>
        route.fulfill( { json: { items: [ link ], total: 1, page: 1, pageSize: 20 } } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/disable` ), async ( route ) =>
    {
        keys.push( `POST ${ keyOf( route ) }` );
        await route.fulfill( { json: linkBody( { url: link.url, enabled: false, options: { apiKeyExpiresAt: apiDate( 90 ) } } ) } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/enable` ), ( route ) =>
        route.fulfill( { json: linkBody( { url: link.url, options: { apiKeyExpiresAt: apiDate( 90 ) } } ) } ) );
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
    await expect( page.getByLabel( "Management key of the link" ) ).toBeFocused();

    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByText( "Remember this link and its key on this device" ).click();
    await expect( page.getByText( "The key is stored unencrypted" ) ).toBeVisible();
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } ) ).toBeFocused();

    const rememberedLinks = page.getByRole( "region", { name: "Remembered on this device" } );

    await page.getByRole( "button", { name: "Sign out" } ).click();
    await rememberedLinks.getByRole( "button", { name: "Open docs" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } ) ).toBeFocused();
    await expect( page.getByText( /\/redirect\/docs$/ ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage\?link=docs$/ );
    await expect( page.getByText( LINK_ID ) ).toBeVisible();
    await expect( page.getByText( "Key expires", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( /^The management key expires on / ) ).toBeVisible();
    await expect( page.getByRole( "tab", { name: "Overview" } ) ).toHaveAttribute( "aria-selected", "true" );
    await expect( page.getByRole( "definition" ).filter( { hasText: /^\s*9\s*$/ } ) ).toBeVisible();
    await expect( page.getByText( "Visits over 12 months" ) ).toBeVisible();
    expect( new Set( statisticsRequests.splice( 0 ) ) ).toEqual( new Set( [ `/v1/link/${ LINK_ID }/statistics?days=365 ${ OWNER_KEY }` ] ) );

    await page.getByRole( "tab", { name: "Overview" } ).press( "ArrowLeft" );

    const statistics = page.getByRole( "region", { name: "Statistics", exact: true } );
    const chart = statistics.getByRole( "slider", { name: "Visits per day" } );

    await expect( statistics.getByText( "Busiest day" ) ).toBeVisible();
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 4 visits$/ );
    await expect( statistics.getByText( "Samsung Internet" ) ).toHaveCount( 0 );
    await expect( statistics.getByText( "Firefox" ) ).toBeVisible();
    await expect( statistics.getByText( "linkedin.com" ) ).toBeVisible();
    await expect( statistics.getByText( "Other sites" ) ).toBeVisible();
    await chart.focus();
    await chart.press( "Home" );
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 0 visits$/ );
    await chart.press( "End" );
    await chart.press( "ArrowLeft" );
    await chart.press( "ArrowLeft" );
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 5 visits$/ );
    await chart.hover( { position: { x: 50, y: 50 } } );
    await expect( chart ).toHaveAttribute( "aria-valuetext", / 0 visits$/ );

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

    const addressForm = page.locator( "form" ).filter( { has: url } );
    const advisory = addressForm.getByRole( "link", { name: "Advisory provided by Google (opens in a new tab)" } );

    await url.fill( "ftp://www.example.org" );
    await url.press( "Enter" );
    await expect( addressForm.getByText( "The address must start with http:// or https://" ) ).toBeVisible();
    await expect( url ).toHaveAttribute( "aria-invalid", "true" );
    await expect( url ).toBeFocused();

    await url.fill( "https://www.example.org/login" );
    await url.press( "Enter" );
    await expect( addressForm.getByText( UNSAFE_URL_MESSAGE ) ).toBeVisible();
    await expect( url ).toHaveAttribute( "aria-invalid", "true" );
    await expect( advisory ).toBeVisible();

    await url.fill( "https://www.example.org/new" );
    await expect( advisory ).toHaveCount( 0 );
    await url.press( "Enter" );
    await expect( page.getByText( "Saved." ) ).toBeVisible();

    const slug = page.getByRole( "textbox", { name: "Link ending" } );

    const slugQuestion = page.getByRole( "group", { name: "Replace the ending docs?" } );

    await slug.fill( "taken" );
    await slug.press( "Enter" );
    await expect( slugQuestion ).toBeFocused();
    await slugQuestion.getByRole( "button", { name: "Cancel" } ).click();
    await expect( slug ).toBeFocused();
    await slug.press( "Enter" );
    await slugQuestion.getByRole( "button", { name: "Replace it for good" } ).click();
    await expect( slug ).toBeFocused();
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );
    await expect( page.getByText( "This slug is already taken." ) ).toBeVisible();

    await page.getByRole( "tab", { name: "Key expires soon" } ).click();

    const reminder = page.getByRole( "textbox", { name: "Reminder email" } );

    await expect( page.getByText( "Be reminded a week, then a day before the key expires." ) ).toBeVisible();
    await reminder.fill( "owner@example.org" );
    await reminder.press( "Enter" );
    await expect( page.getByRole( "button", { name: "Remove" } ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( slug ).toHaveValue( "taken" );

    const password = page.getByRole( "textbox", { name: "Password" } );

    await page.getByRole( "tab", { name: "Overview" } ).click();
    await page.getByRole( "tab", { name: "Overview" } ).press( "ArrowRight" );
    await expect( page.getByRole( "tab", { name: "Settings" } ) ).toBeFocused();
    await expect( slug ).toHaveValue( "taken" );
    await page.getByRole( "button", { name: "Sign out" } ).click();
    await expect( page.getByRole( "dialog", { name: "Leave without saving?" } ) ).toBeVisible();
    await page.getByRole( "button", { name: "Stay on this page" } ).click();

    await page.getByRole( "button", { name: "Show the password" } ).click();
    await expect( password ).toHaveAttribute( "type", "text" );

    const visitLimit = page.getByRole( "spinbutton", { name: "Visit limit" } );

    await visitLimit.fill( "250" );
    await visitLimit.press( "Enter" );
    await expect.poll( () => patches ).toEqual( [
        { field: "url", value: "https://www.example.org/login" },
        { field: "url", value: "https://www.example.org/new" },
        { field: "slug", value: "taken" },
        { field: "reminderEmail", value: "owner@example.org" },
        { field: "maxVisits", value: "250" }
    ] );

    await page.getByRole( "tab", { name: "Key expires soon" } ).click();
    await page.getByRole( "button", { name: "Replace the key" } ).click();
    await expect( page.getByRole( "group", { name: "Replace the key of docs? The old one stops working at once." } ) ).toBeFocused();
    await page.getByRole( "button", { name: "Replace the key" } ).click();
    await expect( page.getByText( "The new management key is shown only once." ) ).toBeVisible();
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    await expect( page.getByText( "Copy the new management key from the alert above: it is shown only once." ) ).toBeVisible();
    await expect( page.getByText( /^The management key expires on / ) ).toHaveCount( 0 );
    await page.getByRole( "tab", { name: "Statistics" } ).click();
    await expect.poll( () => statisticsRequests.at( -1 ) ).toBe( `/v1/link/${ LINK_ID }/statistics?days=30 ${ NEW_KEY }` );
    await page.getByRole( "tab", { name: "Settings" } ).click();

    const remove = page.getByRole( "button", { name: "Delete", exact: true } );
    const question = page.getByRole( "group", { name: "Delete docs?" } );

    await page.getByRole( "button", { name: "Disable", exact: true } ).click();
    await expect( page.getByRole( "button", { name: "Enable", exact: true } ) ).toBeFocused();
    await expect( page.getByText( "The link is disabled: enable it to change its settings." ) ).toBeVisible();
    await expect( remove ).toBeEnabled();
    await expect( page.getByRole( "button", { name: "Replace the ending" } ) ).toBeDisabled();
    await expect( page.getByText( "The link is disabled." ) ).toBeVisible();
    await expect( url ).toBeDisabled();
    await page.getByRole( "button", { name: "Enable", exact: true } ).click();
    await expect( url ).toBeEnabled();

    await page.getByRole( "tab", { name: "Overview" } ).click();
    await expect( page.getByText( "https://www.example.org/new", { exact: true } ) ).toBeVisible();

    const reason = page.getByLabel( "Why trust this link?" );

    await reason.fill( "My own documentation, linked from my website." );
    await page.getByRole( "button", { name: "Ask for trust" } ).click();
    await expect( page.getByText( "Pending" ) ).toBeVisible();
    await expect( page.getByText( "My own documentation, linked from my website." ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByText( "The settings are locked until an administrator answers the trust request" ) ).toBeVisible();
    await expect( page.getByRole( "textbox", { name: "Target address" } ) ).toBeDisabled();
    await expect( page.getByRole( "button", { name: "Replace the ending" } ) ).toBeDisabled();
    await page.getByRole( "tab", { name: "Key", exact: true } ).click();
    await expect( page.getByRole( "button", { name: "Replace the key" } ) ).toBeEnabled();
    await page.getByRole( "tab", { name: "Settings" } ).click();

    await remove.focus();
    await page.keyboard.press( "Enter" );
    await expect( question ).toBeFocused();
    await expect( question ).toHaveAccessibleDescription( /^Its management key, its webhook and its MQTT broker are deleted too/ );
    await page.getByRole( "button", { name: "Cancel" } ).click();
    await expect( remove ).toBeFocused();
    await remove.dblclick();
    await expect( question ).toBeVisible();
    await page.getByRole( "button", { name: "Delete for good" } ).click();
    await expect( page.getByRole( "status" ).filter( { hasText: "Link deleted" } ) ).toHaveText( "Link deleted The link docs is deleted." );
    await expect( page.getByRole( "button", { name: "Open the link" } ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage$/ );
    await expect( rememberedLinks ).toHaveCount( 0 );
    expect( await page.evaluate( () => localStorage.getItem( "raven:remembered-links" ) ) ).toBeNull();
    expect( keys ).toEqual( [
        ...Array.from( { length: 5 }, () => `PATCH ${ OWNER_KEY }` ),
        `POST ${ NEW_KEY }`,
        `DELETE ${ NEW_KEY }`
    ] );
} );

test( "Says why an expiring key cannot be replaced while its link is disabled", async ( { page } ) =>
{
    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: linkBody( { enabled: false, trustRequest: null, options: { apiKeyExpiresAt: apiDate( 3 ) } } ) } ) );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByRole( "textbox", { name: "Short link" } ).fill( "docs" );
    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();

    const replace = page.getByRole( "button", { name: "Replace it now" } );

    await expect( replace ).toBeDisabled();
    await expect( replace ).toHaveAccessibleDescription( "The link is disabled: enable it to change its settings." );
} );

test( "Asks before a key is replaced from its alert, takes back an emptied field and warns of a limit already reached", async ( { page } ) =>
{
    const patches: unknown[] = [];
    let rotations = 0;
    const link = linkBody( { trustRequest: null, options: { visits: 12, maxVisits: 100, apiKeyExpiresAt: apiDate( 3 ) } } );

    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: link } ) );
    await page.route( api( `/v1/link/${ LINK_ID }` ), async ( route ) =>
    {
        patches.push( route.request().postDataJSON() );
        await route.fulfill( { json: { ...link, options: { ...link.options, maxVisits: 5 } } } );
    } );
    await page.route( `${ api( `/v1/link/${ LINK_ID }/api-key/links` ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ link, { ...link, id: "other-link", slug: "blog" } ] ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/api-key/rotate` ), async ( route ) =>
    {
        rotations += 1;
        await route.fulfill( { json: linkBody( { trustRequest: null, options: { apiKey: NEW_KEY, apiKeyExpiresAt: apiDate( 90 ) } } ) } );
    } );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByRole( "textbox", { name: "Short link" } ).fill( "docs" );
    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();

    const replace = page.getByRole( "button", { name: "Replace it now" } );
    const keyQuestion = page.getByRole( "group", { name: /^Replace the key/ } );

    await replace.click();
    await expect( keyQuestion ).toBeFocused();
    await expect( keyQuestion ).toContainText( "2" );
    await keyQuestion.getByRole( "button", { name: "Cancel" } ).click();
    await expect( replace ).toBeFocused();
    expect( rotations ).toBe( 0 );

    await page.getByRole( "tab", { name: "Settings" } ).click();

    const url = page.getByRole( "textbox", { name: "Target address" } );
    const limit = page.getByRole( "spinbutton", { name: "Visit limit" } );
    const limitQuestion = page.getByRole( "group", { name: "Set the limit to 5? The link already has 12 visits." } );

    await url.fill( "" );
    await expect( url ).toHaveAccessibleDescription( "This field cannot be empty." );
    await page.getByRole( "button", { name: "Cancel: Target address" } ).click();
    await expect( url ).toHaveValue( link.url );

    await limit.fill( "5" );
    await limit.press( "Enter" );
    await expect( limitQuestion ).toHaveAccessibleDescription( "The link closes at once." );
    expect( patches ).toEqual( [] );
    await page.getByRole( "button", { name: "Cancel", exact: true } ).click();
    await page.getByRole( "button", { name: "Open the \"Key\" tab" } ).click();
    await expect( page.getByRole( "tab", { name: "Key expires soon" } ) ).toBeFocused();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await limit.press( "Enter" );
    await page.getByRole( "button", { name: "Save this limit" } ).click();
    await expect.poll( () => patches ).toEqual( [ { field: "maxVisits", value: "5" } ] );

    await expect( replace ).toBeHidden();
    await page.getByRole( "tab", { name: "Overview" } ).click();
    await replace.click();
    await keyQuestion.getByRole( "button", { name: "Replace the key" } ).click();
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    expect( rotations ).toBe( 1 );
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

    await expect( page.getByText( "Under review", { exact: true } ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByText( "The link was reported: it accepts no change" ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Disable", exact: true } ) ).toBeDisabled();
} );

test( "Locks the trust request of a link rejected less than 30 days ago, then offers it again", async ( { page } ) =>
{
    let age = 10;

    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: linkBody( {
        options: { apiKeyExpiresAt: apiDate( 90 ) },
        trustRequest: {
            id: "0193b6a0-0000-7000-8000-00000000cccc",
            reason: "My own documentation.",
            status: "rejected",
            createdAt: apiDate( -age ),
            reviewedAt: apiDate( 1 - age )
        }
    } ) } ) );

    for ( const isTooSoon of [ true, false ] )
    {
        age = isTooSoon ? 10 : 31;

        await page.goto( "/manage", { waitUntil: "networkidle" } );
        await page.getByLabel( "Short link" ).fill( "docs" );
        await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
        await page.getByRole( "button", { name: "Open the link" } ).click();

        const reason = page.getByLabel( "Why trust this link?" );

        await expect( page.getByText( /^Your last request was rejected on / ) ).toBeVisible();
        const wait = page.getByText( /^Time between two requests: 30 days\. You can send the next one from / );

        await expect( wait ).toHaveCount( isTooSoon ? 1 : 0 );
        await expect( reason ).toBeEnabled( { enabled: !isTooSoon } );
    }
} );

test( "Says why a link is trusted and leaves its actions in place while its report waits for a review", async ( { page } ) =>
{
    const reasons = [
        { trustedBy: null, reason: "This link is trusted." },
        { trustedBy: "access_key", reason: /created or changed with an access key that grants trust\.$/ },
        { trustedBy: "administrator", reason: "An administrator approved this link." },
        { trustedBy: "domain", reason: "This link was approved automatically because its domain is trusted." }
    ];

    for ( const { trustedBy, reason } of reasons )
    {
        await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( {
            json: linkBody( { trustRequest: null, trusted: true, trustedBy, reported: true, options: { apiKeyExpiresAt: apiDate( 90 ) } } )
        } ) );

        await page.goto( "/manage", { waitUntil: "networkidle" } );
        await page.getByLabel( "Short link" ).fill( "docs" );
        await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
        await page.getByRole( "button", { name: "Open the link" } ).click();

        const trust = page.getByRole( "region", { name: "Trust" } );

        await expect( trust.getByText( reason ) ).toBeVisible();
        await expect( trust.getByText( "Visitors go straight to the address, without the warning page." ) ).toBeVisible();
    }

    await expect( page.getByText( "Active", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "Under review", { exact: true } ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByText( "The link was reported" ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Disable", exact: true } ) ).toBeEnabled();
} );

test( "Lets the administrator search every link, open one and come back to the results, with the browser history too", async ( { page } ) =>
{
    const patches: unknown[] = [];
    const searches: string[] = [];
    const statisticsRequests: string[] = [];
    const reported = linkBody( { id: "0193b6a0-0000-7000-8000-00000000bbbb", slug: "flagged", reported: true } );

    await serveStatistics( page, statisticsRequests );
    await page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        const params = new URL( route.request().url() ).searchParams;

        searches.push( `${ params.get( "query" ) }:${ params.get( "page" ) }:${ keyOf( route ) }` );
        await route.fulfill( { json: { items: [ linkBody( { totalVisits: 0 } ), { ...reported, totalVisits: 0 } ], total: 25, page: Number( params.get( "page" ) ), pageSize: 20 } } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/manage` ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null, options: {
        apiKeyExpiresAt: apiDate( 60 ),
        passwordProtected: true,
        reminder: { email: "owner@example.org", confirmed: true }
    } } ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }` ), async ( route ) =>
    {
        patches.push( route.request().postDataJSON() );
        await route.fulfill( { json: linkBody() } );
    } );
    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null } ) } ) );
    await page.route( `${ api( `/v1/link/${ LINK_ID }/api-key/links` ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ linkBody() ] ) } ) );
    await page.route( api( `/v1/link/${ reported.id }/manage` ), ( route ) => fulfillError( route, 403, "The specified shortcut link has been reported by one or more users." ) );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await expect( page.getByText( "Never stored on this device." ) ).toBeVisible();
    await expect( page.getByLabel( "Short link" ) ).toHaveCount( 0 );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "textbox", { name: "Administrator key" } ) ).toBeFocused();
    await expect( page.getByText( "Enter the key." ) ).toBeVisible();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "A bird's-eye view. Manage the instance" } ) ).toBeFocused();
    await expect( page.getByRole( "tab", { name: "Links" } ) ).toHaveAttribute( "aria-selected", "true" );
    await expect( page.getByText( "25 links" ) ).toBeVisible();
    await expect( page.getByText( "Page 1 of 2" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Next" } ).click();
    await expect( page.getByText( "Page 2 of 2" ) ).toBeVisible();
    await expect( page.getByRole( "heading", { name: "Links found" } ) ).toBeFocused();
    await page.getByRole( "searchbox", { name: "Search the links" } ).fill( "docs" );
    await page.getByRole( "button", { name: "Previous" } ).click();
    await expect( page.getByText( "Page 1 of 2" ) ).toBeVisible();
    await page.getByRole( "button", { name: "Next" } ).click();
    await expect( page.getByText( "Page 2 of 2" ) ).toBeVisible();
    await page.getByRole( "button", { name: "Search", exact: true } ).click();
    await expect( page.getByText( "Page 1 of 2" ) ).toBeVisible();
    expect( searches ).toEqual( [ `:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }`, `:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }`, `docs:1:${ ADMIN_KEY }` ] );

    await page.getByRole( "button", { name: "Manage flagged" } ).click();
    await expect( page.getByText( "The specified shortcut link has been reported by one or more users." ) ).toBeVisible();

    const managed = page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } );
    const searchbox = page.getByRole( "searchbox", { name: "Search the links" } );

    await page.getByRole( "button", { name: "Manage docs" } ).click();
    await expect( managed ).toBeVisible();
    await page.getByRole( "tab", { name: "Key", exact: true } ).click();
    await expect( page.getByRole( "textbox", { name: "Reminder email" } ) ).toHaveValue( "owner@example.org" );
    await expect( page.getByText( "Confirmed: reminders come a week, then a day before the key expires." ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage\?q=docs&link=docs&tab=key$/ );

    await page.locator( "form" ).filter( { has: page.getByRole( "textbox", { name: "Reminder email" } ) } ).getByRole( "button", { name: "Remove" } ).click();
    await expect( page.getByRole( "group", { name: "Remove the reminder address?" } ) ).toBeFocused();
    await page.getByRole( "button", { name: "Cancel" } ).click();
    expect( patches ).toEqual( [] );

    await page.getByRole( "tab", { name: "Settings" } ).click();
    await expect( page.getByRole( "textbox", { name: "Password" } ) ).toHaveAttribute( "placeholder", SAVED_SECRET );
    await page.getByRole( "button", { name: "Remove: Password" } ).click();
    await expect( page.getByRole( "group", { name: "Remove the password?" } ) ).toBeFocused();
    expect( patches ).toEqual( [] );
    await page.getByRole( "button", { name: "Remove the password" } ).click();
    await expect( page.getByRole( "textbox", { name: "Password" } ) ).toBeFocused();
    await expect( page.getByRole( "textbox", { name: "Password" } ) ).not.toHaveAttribute( "placeholder" );
    await expect( page.getByText( "Saved." ) ).toBeVisible();
    expect( patches ).toEqual( [ { field: "password", value: "" } ] );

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
    expect( searches ).toEqual( [ `:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }`, `:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }`, `docs:1:${ ADMIN_KEY }`, `:2:${ ADMIN_KEY }` ] );

    const instanceTab = page.getByRole( "tab", { name: "Statistics" } );
    const instance = page.getByRole( "region", { name: "Instance statistics" } );

    await instanceTab.click();
    await expect( instance.getByText( "Reports: 1 · Trust: 2" ) ).toBeVisible();
    await expect( instance.getByRole( "button", { name: "Open the reviews" } ) ).toBeVisible();
    await expect( instance.getByRole( "slider", { name: "Links created per day" } ) ).toHaveAttribute( "aria-valuetext", / 0 links$/ );
    await instance.getByRole( "button", { name: "Manage docs" } ).click();
    await expect( managed ).toBeVisible();
    await page.getByRole( "button", { name: "Back to the search" } ).click();
    await expect( instanceTab ).toHaveAttribute( "aria-selected", "true" );
    await page.getByRole( "tab", { name: "Links" } ).click();
    await expect( page.getByText( "Page 2 of 2" ) ).toBeVisible();
    expect( searches ).toHaveLength( 6 );
    expect( statisticsRequests ).toContain( `/v1/statistics?days=30 ${ ADMIN_KEY }` );

    await page.getByRole( "button", { name: "Sign out" } ).click();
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

test( "Lets the creator attach links to one key, open and detach them, and keeps each new key in view", async ( { page, isMobile } ) =>
{
    const guestKey = "guest-key-0000000000000000000000000000000=";
    const expiredKey = "expired-key-00000000000000000000000000000=";
    const detachedKeys: Record<string, string> = { other: NEW_KEY, docs: "docs-key-00000000000000000000000000000000=" };
    const calls: string[] = [];
    const build = ( slug: string, id: string, enabled = true ) =>
        linkBody( { id, slug, enabled, trustRequest: null, options: { apiKeyExpiresAt: apiDate( 60 ) } } );
    const docs = build( "docs", LINK_ID );
    const other = build( "other", "0193b6a0-0000-7000-8000-00000000cccc" );
    const paused = build( "paused", "0193b6a0-0000-7000-8000-00000000dddd", false );
    const guest = build( "guest", "0193b6a0-0000-7000-8000-00000000eeee" );
    const links = [ docs, other, paused, guest ];
    const holders: Record<string, string> = { docs: OWNER_KEY, other: OWNER_KEY, paused: OWNER_KEY, guest: guestKey };
    let isFull = true;

    await page.route( ( url ) => url.href.startsWith( api( "/v1/link/" ) ), async ( route ) =>
    {
        const [ identifier, ...action ] = new URL( route.request().url() ).pathname.replace( "/v1/link/", "" ).split( "/" );
        const link = links.find( ( { id, slug } ) => id === identifier || slug === identifier );
        const key = keyOf( route );

        if ( link === undefined )
        {
            await fulfillError( route, 404, "This short link does not exist." );

            return;
        }

        if ( key === expiredKey )
        {
            await route.fulfill( {
                status: 403,
                headers: { "Access-Control-Expose-Headers": "X-RVN-Api-Key-Rotation-Deadline", "X-RVN-Api-Key-Rotation-Deadline": "2027-01-10T10:00:00+00:00" },
                json: { code: 403, message: "Rotate it with \"POST /v1/link/{identifier}/api-key/rotate\"." }
            } );

            return;
        }

        if ( key !== holders[ link.slug ] )
        {
            await fulfillError( route, 403, "This key is not valid. Check it and try again." );

            return;
        }

        if ( route.request().method() !== "GET" )
        {
            calls.push( [ route.request().method(), link.slug, ...action, key ].join( " " ) );
        }

        switch ( action.join( "/" ) )
        {
            case "api-key/links":
            {
                const items = links.filter( ( { slug } ) => holders[ slug ] === key );

                await route.fulfill( { json: { items, total: items.length, page: 1, pageSize: 20 } } );
                break;
            }
            case "api-key/attach":
            {
                if ( isFull )
                {
                    isFull = false;
                    await fulfillError( route, 409, "This management key already manages 3 short links, the most this instance allows." );
                    break;
                }

                holders[ link.slug ] = ( route.request().postDataJSON() as { apiKey: string } ).apiKey;
                await route.fulfill( { json: link } );
                break;
            }
            case "api-key/detach":
            {
                holders[ link.slug ] = detachedKeys[ link.slug ] ?? "";
                await route.fulfill( { json: { ...link, options: { ...link.options, apiKey: holders[ link.slug ] } } } );
                break;
            }
            case "manage":
                await route.fulfill( { json: link } );
                break;
            default:
                await route.fulfill( { status: 204 } );
        }
    } );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByLabel( "Short link" ).fill( "docs" );
    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByLabel( "Remember this link and its key on this device" ).check();
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await page.getByRole( "tab", { name: "Key" } ).click();
    await expect( page.getByText( "3 links" ) ).toBeVisible();
    await expect( page.getByRole( "listitem" ).filter( { hasText: "docs" } ).getByText( "This link" ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Manage docs" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Detach paused" } ) ).toBeDisabled();
    await expect( page.getByText( "Enable this link to detach it." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Detach other" } ).click();
    await expect( page.getByRole( "group", { name: "Detach other?" } ) ).toBeFocused();
    await expect( page.getByRole( "group", { name: "Detach other?" } ) ).toHaveAccessibleDescription( /The shared key no longer opens it\.$/ );
    await page.getByRole( "button", { name: "Cancel" } ).click();
    await expect( page.getByRole( "button", { name: "Detach other" } ) ).toBeFocused();
    await page.getByRole( "button", { name: "Detach other" } ).click();
    await page.getByRole( "button", { name: "Detach the link" } ).click();
    await expect( page.getByText( "A detached link has its own key, shown only once." ) ).toBeVisible();
    await expect( page.getByRole( "group", { name: "New keys" } ) ).toBeFocused();
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    await expect( page.getByText( "2 links" ) ).toBeVisible();

    const form = page.getByRole( "form", { name: "Attach another link" } );
    const linkField = form.getByLabel( "Short link" );
    const keyField = form.getByLabel( "Current management key of that link" );
    const submit = form.getByRole( "button", { name: "Attach the link" } );

    await submit.click();
    await expect( linkField ).toBeFocused();
    await expect( form.getByText( "Enter the short link." ) ).toBeVisible();
    await expect( form.getByText( "Enter the key." ) ).toBeVisible();

    for ( const [ name, key, message ] of [
        [ "not a link", guestKey, "This is not a short link, an ending or a UUID." ],
        [ "unknown", guestKey, "This short link does not exist." ],
        [ "guest", "wrong-key", "This key is not valid. Check it and try again." ],
        [ "guest", expiredKey, "This management key has expired. Sign in with it to replace it, then attach the link." ]
    ] as const )
    {
        await linkField.fill( name );
        await keyField.fill( key );
        await submit.click();
        await expect( form.getByText( message ) ).toBeVisible();
        await expect( name === "guest" ? keyField : linkField ).toBeFocused();
    }

    await keyField.fill( guestKey );
    await submit.click();

    const warning = form.getByRole( "group", { name: "Attaching this link deletes its current key." } );

    await expect( warning ).toBeFocused();
    await warning.getByRole( "button", { name: "Cancel" } ).click();
    await expect( linkField ).toBeFocused();
    await submit.click();
    await warning.getByRole( "button", { name: "Attach and delete its key" } ).click();
    await expect( form.getByText( "This management key already manages 3 short links" ) ).toBeVisible();
    await submit.click();
    await warning.getByRole( "button", { name: "Attach and delete its key" } ).click();
    await expect( form.getByText( "guest is now managed with this key." ) ).toBeVisible();
    await expect( linkField ).toBeFocused();
    await expect( page.getByText( "3 links" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Manage guest" } ).click();
    await expect( page ).toHaveURL( /\/manage\?link=guest$/ );
    await expect( page.getByRole( "tab", { name: "Overview" } ) ).toHaveAttribute( "aria-selected", "true" );
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Key" } ).click();
    await page.getByRole( "button", { name: "Manage docs" } ).click();
    await expect( page ).toHaveURL( /\/manage\?link=docs$/ );

    await page.getByRole( "tab", { name: "Key" } ).click();
    await page.getByRole( "button", { name: "Detach docs" } ).click();
    await expect( page.getByText( "It gets a key of its own" ) ).toBeVisible();
    await page.getByRole( "button", { name: "Detach the link" } ).click();
    await expect( page.getByText( "1 link", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: /^Detach / } ) ).toHaveCount( 0 );
    expect( await page.evaluate( () => localStorage.getItem( "raven:remembered-links" ) ) ).toContain( detachedKeys.docs );

    await page.getByRole( "tab", { name: "Settings" } ).click();
    await page.getByRole( "button", { name: "Delete", exact: true } ).click();
    await page.getByRole( "button", { name: "Delete for good" } ).click();
    await expect( page.getByText( "The link docs is deleted." ) ).toBeVisible();
    await expect( page.getByText( NEW_KEY ) ).toBeVisible();
    await expect( page.getByText( detachedKeys.docs ?? "" ) ).toHaveCount( 0 );

    if ( !isMobile )
    {
        await page.getByRole( "link", { name: "Shorten links" } ).first().click();

        const dialog = page.getByRole( "dialog", { name: "Leave without your keys?" } );

        await expect( dialog.getByRole( "button", { name: "Download and continue" } ) ).toBeFocused();
        expect( await dialog.evaluate( ( element ) => getComputedStyle( element, "::backdrop" ).backgroundColor ) )
            .toBe( "rgba(0, 0, 0, 0.6)" );
        await dialog.getByRole( "button", { name: "Stay on this page" } ).click();
        await expect( dialog ).toBeHidden();
    }

    await page.getByRole( "button", { name: "I saved it" } ).click();
    await expect( page.getByText( NEW_KEY ) ).toHaveCount( 0 );

    expect( calls ).toEqual( [
        `POST other api-key detach ${ OWNER_KEY }`,
        `POST guest api-key attach ${ guestKey }`,
        `POST guest api-key attach ${ guestKey }`,
        `POST docs api-key detach ${ OWNER_KEY }`,
        `DELETE docs ${ detachedKeys.docs }`
    ] );
} );

test( "Lets the administrator act on a link from its row, turn the pages by number and switch the features and the keys of the instance", async ( { page, context } ) =>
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
            ? `PATCH settings ${ JSON.stringify( body.smtp ) } ${ JSON.stringify( body.mqttTlsPortsOnly ) } ${ JSON.stringify( body.maxLinksPerKey ) } ${ JSON.stringify( body.reservedSlugs ) } ${ JSON.stringify( body.operatorWebhook ) }`
            : `${ route.request().method() } instance ${ JSON.stringify( body ) }` );

        if ( body?.mqtt === false )
        {
            await fulfillError( route, 500, "The API failed. Try again later." );

            return;
        }

        const features = isSettings ? {} : body as Record<string, boolean> | null;

        await route.fulfill( { json: instanceBody( features ?? {}, { admin: true } ) } );
    } );

    await context.grantPermissions( [ "clipboard-read", "clipboard-write" ] );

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

    await page.getByRole( "button", { name: "Actions for docs" } ).click();
    await page.getByRole( "button", { name: "Copy the short link" } ).click();
    await expect( page.getByText( "Copied", { exact: true } ) ).toBeVisible();
    expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toMatch( /\/redirect\/docs$/ );

    await page.getByRole( "tab", { name: "Settings" } ).click();

    const webhooks = page.getByRole( "checkbox", { name: "Webhooks" } );
    const mqtt = page.getByRole( "checkbox", { name: "MQTT brokers" } );

    await expect( webhooks ).toBeChecked();
    await webhooks.press( "Space" );
    await expect( webhooks ).not.toBeChecked();
    await expect( page.getByRole( "listitem" ).filter( { has: webhooks } ).getByText( "Saved." ) ).toBeVisible();
    await expect( mqtt ).toBeEnabled();
    await mqtt.press( "Space" );
    await expect( page.getByText( "The API failed. Try again later." ) ).toBeVisible();
    await expect( mqtt ).toBeChecked();

    const mailServer = page.getByRole( "checkbox", { name: "Mail server" } );

    await openSettings( page, "Mail and notifications" );
    await mailServer.press( "Space" );
    await page.getByRole( "textbox", { name: "SMTP host" } ).fill( "smtp.example.com" );
    await page.getByRole( "radio", { name: "Implicit TLS" } ).check();
    await page.getByRole( "textbox", { name: "Username" } ).fill( "raven@example.com" );
    await page.getByLabel( "Password", { exact: true } ).fill( "smtp-password" );

    await page.getByRole( "checkbox", { name: "Administrator webhook" } ).press( "Space" );
    await expect( page.getByRole( "textbox", { name: "Signing secret" } ) ).toBeVisible();
    await page.getByRole( "combobox", { name: "Service" } ).selectOption( "Slack" );
    await expect( page.getByRole( "textbox", { name: "Signing secret" } ) ).toHaveCount( 0 );
    await page.getByRole( "textbox", { name: "Address of the webhook" } ).fill( "https://hooks.slack.com/services/T0/B0/abc" );

    await openSettings( page, "Links and keys" );

    const tlsPorts = page.getByRole( "checkbox", { name: "Accept link brokers on ports 8883 and 443 only" } );

    await expect( tlsPorts ).toBeChecked();
    await tlsPorts.uncheck();
    await page.getByRole( "spinbutton", { name: "Links per key" } ).fill( "250" );
    await page.getByRole( "textbox", { name: "Words", exact: true } ).fill( "login\n\nbank" );
    await page.getByRole( "tab", { name: "Links", exact: true } ).click();
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await openSettings( page, "Links and keys" );
    await expect( page.getByRole( "spinbutton", { name: "Links per key" } ) ).toHaveValue( "250" );
    await expect( page.getByText( /^Not saved yet: .*Links and keys/ ) ).toBeVisible();
    await openSettings( page, "Site" );
    await page.getByRole( "textbox", { name: "Address of the website" } ).scrollIntoViewIfNeeded();
    await expect( page.getByRole( "button", { name: "Save the settings" } ) ).toBeInViewport();
    await page.getByRole( "button", { name: "Save the settings" } ).click();
    await expect( page.getByText( "Settings saved." ) ).toBeVisible();
    await openSettings( page, "Mail and notifications" );
    await expect( mailServer ).not.toBeChecked();

    const keyBody = ( overrides: Record<string, unknown> ) => ( {
        id: "0193b6a0-0000-7000-8000-00000000a001",
        name: "Administrator",
        key: null,
        capabilities: [ "admin" ],
        allowedOrigins: [],
        assistantTools: [],
        active: true,
        createdAt: apiDate( -30 ),
        expiresAt: null,
        revokedAt: null,
        current: false,
        ...overrides
    } );
    const monitoring = keyBody( { id: "0193b6a0-0000-7000-8000-00000000a002", name: "Monitoring", capabilities: [ "captcha_bypass" ] } );
    const assistant = keyBody( {
        id: "0193b6a0-0000-7000-8000-00000000a005",
        name: "Claude Desktop",
        capabilities: [],
        assistantTools: [ "get_link", "list_links", "create_link", "update_link" ]
    } );
    const expired = keyBody( { id: "0193b6a0-0000-7000-8000-00000000a004", name: "Archive", active: false, expiresAt: apiDate( -1 ) } );

    await page.route( api( "/v1/access-key" ), async ( route ) =>
    {
        if ( route.request().method() === "GET" )
        {
            calls.push( `list keys ${ keyOf( route ) }` );
            await route.fulfill( { json: [ keyBody( { current: true } ), monitoring, assistant, expired ] } );

            return;
        }

        const body = route.request().postDataJSON() as Record<string, unknown>;

        calls.push( `create key ${ JSON.stringify( body ) }` );
        await route.fulfill( {
            status: 201,
            json: keyBody( { id: "0193b6a0-0000-7000-8000-00000000a003", name: body.name, capabilities: body.capabilities, assistantTools: body.assistantTools, key: "partner-secret-key" } )
        } );
    } );
    await page.route( api( `/v1/access-key/${ monitoring.id }` ), async ( route ) =>
    {
        const method = route.request().method();

        calls.push( `${ method } key ${ JSON.stringify( route.request().postDataJSON() ) }` );
        await route.fulfill( {
            json: method === "DELETE"
                ? { ...monitoring, active: false, revokedAt: apiDate( 0 ) }
                : { ...monitoring, name: "Uptime", capabilities: [ "captcha_bypass", "rate_limit_bypass" ] }
        } );
    } );
    await page.route( api( "/v1/access-key/0193b6a0-0000-7000-8000-00000000a001" ), async ( route ) =>
    {
        const body = route.request().postDataJSON() as Record<string, unknown>;

        calls.push( `rename own key ${ JSON.stringify( body ) }` );
        await route.fulfill( { json: keyBody( { ...body, current: true } ) } );
    } );

    await page.getByRole( "tab", { name: "Keys" } ).click();
    await expect( page.getByRole( "tab", { name: "Keys" } ) ).toBeInViewport( { ratio: 0.99 } );
    await expect( page.getByText( "This session", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Change the key of Administrator" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Revoke the key of Administrator" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Change the key of Archive" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Revoke the key of Archive" } ) ).toBeVisible();

    const assistantRow = page.getByRole( "listitem" ).filter( { hasText: "Claude Desktop" } );

    await expect( assistantRow ).toContainText( "AI assistant limited to 4 tools." );
    await expect( assistantRow.getByText( "Read a link" ) ).toBeHidden();
    await assistantRow.getByRole( "button", { name: /^Show the tools/ } ).click();
    await expect( assistantRow.getByText( "Read a link" ) ).toBeVisible();

    await page.getByRole( "button", { name: "New key" } ).click();

    const keyName = page.getByRole( "textbox", { name: "Name", exact: true } );
    const trustedLinks = page.getByRole( "checkbox", { name: /^Create trusted links/ } );

    await expect( keyName ).toBeFocused();
    await page.getByRole( "button", { name: "Create the key" } ).click();
    await expect( page.getByText( "Enter a name for the key." ) ).toBeVisible();
    await expect( keyName ).toBeFocused();
    await keyName.fill( "Partner" );
    await page.getByRole( "checkbox", { name: /^Administrator/ } ).check();
    await expect( trustedLinks ).toBeChecked();
    await expect( trustedLinks ).toBeDisabled();

    const toolLimit = page.getByRole( "checkbox", { name: "Limit an AI assistant to some tools" } );
    const closedTool = page.getByRole( "checkbox", { name: "List the reports", exact: true } );
    const closedNote = page.getByText( "Ticked but closed in the settings: 1." );

    await toolLimit.check();
    await expect( page.getByRole( "group", { name: "Read (all closed in the settings)" } ) ).toBeVisible();
    await expect( closedNote ).toHaveCount( 0 );
    await closedTool.check();
    await expect( closedNote ).toBeVisible();
    await closedTool.uncheck();
    await expect( closedNote ).toHaveCount( 0 );
    await toolLimit.uncheck();
    await page.getByRole( "checkbox", { name: /^Administrator/ } ).uncheck();
    await expect( trustedLinks ).not.toBeChecked();
    await trustedLinks.check();

    const linkTools = page.getByRole( "group", { name: "Link tools", exact: true } ).getByRole( "checkbox" );

    const missingTool = page.getByText( "Tick at least one tool, or remove the limit." );

    await toolLimit.check();
    await expect( page.getByRole( "group", { name: "Administration tools", exact: true } ) ).toHaveCount( 0 );
    await expect( linkTools ).toHaveCount( 22 );

    for ( const group of [ "Read", "Create and change", "Keys and security" ] )
    {
        await page.getByRole( "button", { name: `Untick all: Link tools, ${ group }` } ).click();
    }

    await expect( missingTool ).toHaveCount( 0 );
    await page.getByRole( "button", { name: "Create the key" } ).click();
    await expect( missingTool ).toBeVisible();
    await expect( toolLimit ).toBeFocused();
    await page.getByRole( "checkbox", { name: "Read a link" } ).check();
    await page.getByRole( "button", { name: "Create the key" } ).click();
    await expect( page.getByRole( "group", { name: "New keys" } ) ).toBeFocused();
    await expect( page.getByRole( "listitem" ).filter( { hasText: "Partner" } ) ).toContainText( "AI assistant limited to: Read a link" );
    await page.getByRole( "tab", { name: "Links", exact: true } ).click();
    await expect( page.getByText( "partner-secret-key" ) ).toBeVisible();
    await page.getByRole( "tab", { name: "Keys" } ).click();
    await page.getByRole( "button", { name: "I saved it" } ).click();
    await expect( page.getByText( "partner-secret-key" ) ).toHaveCount( 0 );

    await page.getByRole( "button", { name: "Change the key of Monitoring" } ).click();
    await expect( page.getByRole( "checkbox", { name: /^Skip the anti-robot check/ } ) ).toBeChecked();
    await expect( keyName ).toBeFocused();
    await expect( keyName ).toHaveValue( "Monitoring" );
    await keyName.fill( " " );
    await page.getByRole( "checkbox", { name: /^Skip the rate limit/ } ).check();
    await page.getByRole( "button", { name: "Save" } ).click();
    await expect( page.getByText( "Enter a name for the key." ) ).toBeVisible();
    await keyName.fill( "Uptime" );
    await page.getByRole( "button", { name: "Save" } ).click();
    await expect( page.getByText( "Key saved." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Rename the key of Administrator" } ).click();
    await expect( page.getByRole( "checkbox", { name: /^Skip the rate limit/ } ) ).toHaveCount( 0 );
    await keyName.fill( "Head raven" );
    await page.getByRole( "button", { name: "Save" } ).click();
    await expect( page.getByRole( "button", { name: "Rename the key of Head raven" } ) ).toBeFocused();

    await page.getByRole( "button", { name: "Revoke the key of Uptime" } ).click();
    await expect( page.getByRole( "group", { name: "Revoke the key of Uptime?" } ) ).toBeFocused();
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
        "GET instance null",
        "PATCH settings {\"enabled\":true,\"host\":\"smtp.example.com\",\"port\":587,\"tls\":\"implicit\",\"username\":\"raven@example.com\",\"password\":\"smtp-password\"} false 250 [\"login\",\"bank\"] {\"enabled\":true,\"url\":\"https://hooks.slack.com/services/T0/B0/abc\",\"format\":\"slack\",\"events\":[],\"secret\":null}",
        `list keys ${ ADMIN_KEY }`,
        "GET instance null",
        "create key {\"name\":\"Partner\",\"capabilities\":[\"trusted_links\"],\"expiresAt\":\"\",\"assistantTools\":[\"get_link\"]}",
        `list keys ${ ADMIN_KEY }`,
        "GET instance null",
        "PATCH key {\"name\":\"Uptime\",\"capabilities\":[\"captcha_bypass\",\"rate_limit_bypass\"],\"expiresAt\":\"\",\"assistantTools\":[]}",
        "rename own key {\"name\":\"Head raven\"}",
        "DELETE key null"
    ] );
} );

test( "Changes the webhook of the key and shows its new secret once, then adds a broker", async ( { page } ) =>
{
    const webhook = { url: "https://hooks.example.org/former", format: "generic", events: [ "link.visited" ], enabled: true, secret: null };
    const link = linkBody( { trustRequest: null, options: { apiKeyExpiresAt: apiDate( 90 ), webhook } } );
    const changes: unknown[] = [];
    let isRefused = true;

    await serveStatistics( page );
    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: link } ) );
    await page.route( `${ api( `/v1/link/${ LINK_ID }/api-key/links` ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ link ] ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }` ), async ( route ) =>
    {
        const { options } = route.request().postDataJSON() as { options: Record<string, string> };

        changes.push( options );

        if ( isRefused )
        {
            isRefused = false;
            await fulfillError( route, 400, "The webhook did not answer the verification request." );

            return;
        }

        const changed = { ...webhook, url: "https://hooks.example.net/new", secret: options.webhookUrl ? "whsec_new" : null };
        const mqtt = options.mqttUrl ? { url: options.mqttUrl, topic: options.mqttTopic, events: [], enabled: true } : null;

        await route.fulfill( { json: { ...link, options: { ...link.options, webhook: changed, mqtt } } } );
    } );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByLabel( "Short link" ).fill( "docs" );
    await page.getByRole( "textbox", { name: "Management key" } ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await page.getByRole( "tab", { name: "Key", exact: true } ).click();

    const form = page.getByRole( "form", { name: "Webhook" } );
    const address = form.getByRole( "textbox", { name: "HTTPS address" } );
    const save = form.getByRole( "button", { name: "Save" } );

    await page.getByRole( "button", { name: "Change: Webhook" } ).click();
    await expect( address ).toHaveValue( "https://hooks.example.org/former" );
    await form.getByRole( "button", { name: "Cancel" } ).click();
    await expect( page.getByRole( "button", { name: "Change: Webhook" } ) ).toBeFocused();

    await page.getByRole( "button", { name: "Change: Webhook" } ).click();
    await address.fill( "" );
    await save.click();
    await expect( address ).toBeFocused();
    await expect( form.getByText( "The address must start with https://" ) ).toBeVisible();
    expect( changes ).toEqual( [] );

    await address.fill( "https://hooks.example.net/new" );
    await page.getByRole( "tab", { name: "Overview" } ).click();
    await page.getByRole( "tab", { name: "Key has changes to save" } ).click();
    await expect( address ).toHaveValue( "https://hooks.example.net/new" );
    await save.click();
    await expect( form.getByText( "The webhook did not answer the verification request." ) ).toBeVisible();
    await save.click();
    await expect( page.getByRole( "group", { name: "New keys" } ) ).toBeFocused();
    await expect( page.getByText( "whsec_new" ) ).toBeVisible();
    await expect( page.getByText( "hooks.example.net · Active", { exact: true } ) ).toBeVisible();
    expect( changes[ 1 ] ).toEqual( { webhookUrl: "https://hooks.example.net/new", webhookFormat: "generic", webhookEvents: [ "link.visited" ] } );

    await page.getByRole( "button", { name: "Add: MQTT broker" } ).click();

    const broker = page.getByRole( "form", { name: "MQTT broker" } );

    await broker.getByRole( "textbox", { name: "Broker address" } ).fill( "mqtts://broker.example.org:8883" );
    await broker.getByRole( "button", { name: "Save" } ).click();
    await expect( broker.getByRole( "textbox", { name: "Topic" } ) ).toBeFocused();
    await expect( broker.getByText( "Enter the topic the events go to." ) ).toBeVisible();
    await expect( broker.getByRole( "textbox", { name: "Username (optional)" } ) ).toBeVisible();
    await broker.getByRole( "textbox", { name: "Topic" } ).fill( "raven" );
    await broker.getByRole( "button", { name: "Save" } ).click();
    await expect( page.getByText( "MQTT broker saved." ) ).toBeFocused();
    await expect( page.getByText( "whsec_new" ) ).toBeVisible();
    expect( changes[ 2 ] ).toEqual( { mqttUrl: "mqtts://broker.example.org:8883", mqttTopic: "raven", mqttEvents: [] } );
} );

test( "Names the webhook and the broker of the key by their host alone, then removes the webhook once confirmed", async ( { page } ) =>
{
    const link = linkBody( { trustRequest: null, options: {
        apiKeyExpiresAt: apiDate( 90 ),
        webhook: { url: "https://hooks.example.org/token-of-the-channel", format: "slack", events: [], enabled: false, secret: null },
        mqtt: { url: "mqtts://broker.example.org:8883", topic: "raven", events: [], enabled: true }
    } } );
    const changes: unknown[] = [];

    await serveStatistics( page );
    await page.route( api( "/v1/link/docs/manage" ), ( route ) => route.fulfill( { json: link } ) );
    await page.route( `${ api( `/v1/link/${ LINK_ID }/api-key/links` ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ link ] ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }` ), async ( route ) =>
    {
        changes.push( route.request().method(), route.request().postDataJSON() );
        await route.fulfill( { json: { ...link, options: { ...link.options, webhook: null } } } );
    } );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByLabel( "Short link" ).fill( "docs" );
    await page.getByRole( "textbox", { name: "Management key" } ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await page.getByRole( "tab", { name: "Key", exact: true } ).click();

    await expect( page.getByText( "hooks.example.org · Disabled", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "broker.example.org:8883 · Active", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "token-of-the-channel" ) ).toHaveCount( 0 );

    const settings = page.getByRole( "region", { name: "Settings of the key" } );

    await settings.getByRole( "button", { name: /^Remove/ } ).first().click();
    await expect( page.getByText( "Remove this destination (Webhook)?" ) ).toBeVisible();
    expect( changes ).toEqual( [] );
    await settings.getByRole( "button", { name: /^Remove/ } ).first().click();
    await expect( page.getByText( "Webhook removed." ) ).toBeFocused();
    await expect( page.getByText( "hooks.example.org" ) ).toHaveCount( 0 );
    expect( changes ).toEqual( [ "PUT", { options: { webhookUrl: "" } } ] );
} );
