import type { Page } from "@playwright/test";
import { api, test, expect, linkBody, summaryOf, goToOptions, fulfillError, serveCaptcha } from "./fixtures.js";

/**
 * Management keys of the mocked API: the ones it issues, in order, and the one the reader already holds.
 *
 * @author Claude
 */
const NEW_KEYS = [ "first-new-key-000000000000000000000000000000=", "second-new-key-00000000000000000000000000000=" ];
const HELD_KEY = "held-key-00000000000000000000000000000000000=";

/**
 * One creation the mocked API received.
 *
 * @author Claude
 */
type Creation = { url: string; key: string | undefined; options: Record<string, unknown> | undefined };

/**
 * Answers `POST /v1/link` as the API does: a link sent with a key joins it, and one asking for its management gets the
 * next new key. A target ending in `/missing` is refused once.
 *
 * @param page Page of the test.
 * @param full Key that takes no more links.
 * @returns Creations received, in order.
 * @author Claude
 */
const serveCreations = async ( page: Page, full?: string ): Promise<Creation[]> =>
{
    const creations: Creation[] = [];
    let issued = 0;

    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const { url, options } = route.request().postDataJSON() as Creation;
        const key = route.request().headers().authorization?.replace( "Bearer ", "" );
        const isRetried = creations.some( ( creation ) => creation.url === url );

        creations.push( { url, key, options } );

        if ( url.endsWith( "/missing" ) && !isRetried )
        {
            await fulfillError( route, 400, "The request is invalid.", { url: "The address does not answer (error 404)." } );

            return;
        }

        if ( key !== undefined && key === full )
        {
            await fulfillError( route, 409, "This management key already manages 1 short links, the most this instance allows." );

            return;
        }

        await route.fulfill( { status: 201, json: linkBody( {
            id: `0193b6a0-0000-7000-8000-00000000000${ creations.length }`,
            url,
            slug: `link-${ creations.length }`,
            options: {
                apiKey: key === undefined && options?.apiManagement ? NEW_KEYS[ issued++ ] : null,
                reminder: { email: "owner@example.org", confirmed: true }
            }
        } ) } );
    } );

    return creations;
};

test( "Puts every link on one new key, which the first created link gets, then shows it on each of them", async ( { page } ) =>
{
    const creations = await serveCreations( page );
    const addresses = [ "https://www.example.org/missing", "https://www.example.org/a", "https://www.example.org/b" ];

    await goToOptions( page, addresses );
    await page.getByRole( "textbox", { name: "Reminder email (optional)" } ).fill( "owner@example.org" );
    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await summaryOf( page ).getByRole( "button", { name: "Create the 3 links" } ).click();

    await expect( page.getByText( "One key opens all these links." ) ).toBeVisible();

    await expect( page.getByText( "Your management key is shown only once." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Download the key (.txt)" } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Copy the key" } ) ).toBeVisible();
    await page.getByRole( "button", { name: "I saved it" } ).click();
    await expect( page.getByText( "You saved it. It expires in 3 months." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Download again (.txt)" } ) ).toBeVisible();

    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: /Your links are ready/ } ) ).toBeVisible();

    const newKeyOptions = { apiManagement: true, reminderEmail: "owner@example.org" };

    expect( creations ).toEqual( [
        { url: addresses[ 0 ], key: undefined, options: newKeyOptions },
        { url: addresses[ 1 ], key: undefined, options: newKeyOptions },
        { url: addresses[ 2 ], key: NEW_KEYS[ 0 ], options: undefined },
        { url: addresses[ 0 ], key: NEW_KEYS[ 0 ], options: undefined }
    ] );

    await page.getByRole( "button", { name: "Show the details of link-3" } ).click();
    await expect( page.getByText( NEW_KEYS[ 0 ], { exact: true } ).last() ).toBeVisible();
    await expect( page.getByRole( "link", { name: "Manage this link: link-3 (new tab)" } ) ).toBeVisible();

    const rememberAll = page.getByRole( "checkbox", { name: "Remember these links and their keys on this device" } );
    const remembered = () => page.evaluate( () => ( JSON.parse( localStorage.getItem( "raven:remembered-links" ) ?? "[]" ) as unknown[] ).length );

    await rememberAll.check();
    expect( await remembered() ).toBe( 3 );
    await rememberAll.uncheck();
    expect( await remembered() ).toBe( 0 );
} );

test( "Starts another new key when the instance caps the shared one", async ( { page } ) =>
{
    const creations = await serveCreations( page, NEW_KEYS[ 0 ] );

    await goToOptions( page, [ "https://www.example.org/a", "https://www.example.org/b" ] );
    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await summaryOf( page ).getByRole( "button", { name: "Create the 2 links" } ).click();

    await expect( page.getByText( "The raven is on watch." ) ).toBeVisible();
    await expect( page.getByText( "One key opens all these links." ) ).toHaveCount( 0 );
    expect( creations.map( ( creation ) => creation.key ) ).toEqual( [ undefined, NEW_KEYS[ 0 ], undefined ] );
} );

test( "Checks a key the reader already holds, then puts the links on it without changing its settings", async ( { page } ) =>
{
    const creations = await serveCreations( page );
    let room = 1;

    await page.route( api( "/v1/api-key" ), async ( route ) =>
    {
        const key = route.request().headers().authorization?.replace( "Bearer ", "" );

        if ( key === "admin" )
        {
            await fulfillError( route, 401, "The key is missing." );
        }
        else if ( key === "expired" )
        {
            await route.fulfill( {
                status: 403,
                json: { code: 403, message: "This key has expired." },
                headers: {
                    "Access-Control-Allow-Origin": "*",
                    "Access-Control-Expose-Headers": "X-RVN-Api-Key-Rotation-Deadline",
                    "X-RVN-Api-Key-Rotation-Deadline": "2027-01-10T10:00:00+00:00"
                }
            } );
        }
        else if ( key === HELD_KEY )
        {
            await route.fulfill( { json: {
                links: 12,
                maxLinks: 12 + room,
                latestSlug: "winter-sale",
                expiresAt: { date: "2027-03-14 08:16:23.000000", timezone: "UTC", timezone_type: 3 }
            } } );
        }
        else
        {
            await fulfillError( route, 403, "This key is not valid. Check it and try again." );
        }
    } );
    await page.addInitScript( ( key ) => localStorage.setItem( "raven:remembered-links", JSON.stringify( [
        { id: "1", slug: "winter-sale", key },
        { id: "2", slug: "summer-sale", key },
        { id: "3", slug: "a-slug-of-fifty-characters-for-the-spring-newsletter", key: "replaced" }
    ] ) ), HELD_KEY );

    await goToOptions( page, [ "https://www.example.org/a", "https://www.example.org/b" ] );

    const summary = page.getByRole( "complementary", { name: "Summary" } );
    const createButton = summaryOf( page ).getByRole( "button", { name: "Create the 2 links" } );
    const field = page.getByRole( "textbox", { name: "Your management key" } );
    const check = page.getByRole( "button", { name: "Check", exact: true } );
    const change = page.getByRole( "button", { name: "Use another key" } );

    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await page.getByRole( "textbox", { name: "Reminder email (optional)" } ).fill( "owner@example.org" );
    await page.getByRole( "radio", { name: "A key I already have" } ).check();
    await expect( page.getByRole( "textbox", { name: "Reminder email (optional)" } ) ).toHaveCount( 0 );
    await expect( createButton ).toHaveAccessibleDescription( "Check your management key to continue." );
    await createButton.click();
    await expect( field ).toBeFocused();

    for ( const [ key, refusal ] of [
        [ "wrong", "This key is not valid. Check it and try again." ],
        [ "expired", "This management key has expired. Replace it on the \"Manage a link\" page, then come back with the new one." ],
        [ "admin", "This is an administrator key, not a management key. Apply it in the summary instead." ]
    ] )
    {
        await field.fill( key );
        await check.click();
        await expect( field ).toHaveAccessibleDescription( refusal );
        await expect( field ).toBeFocused();
    }

    await field.fill( "w" );
    await expect( field ).toHaveAccessibleDescription( /Forgotten when you leave this form/ );

    const replaced = page.getByRole( "button", { name: "Use the key of a-slug-of-fifty-characters-for-the-spring-newsletter" } );

    await expect( check ).toBeInViewport( { ratio: 0.99 } );
    await replaced.click();
    await expect( replaced ).toBeFocused();
    await expect( replaced ).toHaveAccessibleDescription( /^The key remembered for a-slug-of-fifty-characters-for-the-spring-newsletter no longer works/ );
    await expect( field ).toHaveAttribute( "aria-invalid", "false" );

    await field.fill( HELD_KEY );
    await field.press( "Enter" );
    await expect( change ).toBeFocused();
    await expect( change ).toHaveAccessibleDescription( /^This key manages 12 links, .* Not enough room: this key can take 1 more/ );
    await expect( page.getByText( "This key manages 12 links, winter-sale being the latest. It expires on 14 Mar 2027, 08:16." ) ).toBeVisible();
    await expect( page.getByText( "Not enough room: this key can take 1 more." ) ).toBeVisible();
    await expect( createButton ).toHaveAccessibleDescription( "Your key has no room for all these links." );

    room = 88;
    await change.click();
    await expect( field ).toBeFocused();
    await expect( page.getByRole( "group", { name: "Or use the key of a link remembered on this device" } ).getByRole( "button" ) ).toHaveCount( 2 );
    await page.getByRole( "button", { name: "Use the key of winter-sale" } ).click();
    await expect( page.getByText( "It can take 88 more links." ) ).toBeVisible();
    await expect( summary.getByText( "Your existing key" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Webhook and MQTT broker Advanced" } ).click();
    await expect( page.getByRole( "checkbox", { name: "Webhook" } ) ).toBeDisabled();
    await expect( page.getByText( "These links follow the settings of your key." ) ).toHaveCount( 2 );

    await createButton.click();
    await expect( page.getByText( "Your links are managed with the key you chose." ) ).toBeVisible();
    await expect( page.getByText( /Confirm the reminders within 7 days/ ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Download the keys (.txt)" } ) ).toHaveCount( 0 );
    await expect( page.getByText( HELD_KEY ) ).toHaveCount( 0 );
    await expect( page.getByRole( "link", { name: "Manage this link: link-1 (new tab)" } ) ).toBeVisible();
    expect( creations ).toEqual( [
        { url: "https://www.example.org/a", key: HELD_KEY, options: undefined },
        { url: "https://www.example.org/b", key: HELD_KEY, options: undefined }
    ] );
} );

test( "Keeps the key of the submission while the links are created, and offers a new one when it was refused", async ( { page } ) =>
{
    const creations = await serveCreations( page, HELD_KEY );
    const answer = Promise.withResolvers<null>();

    await page.route( api( "/v1/api-key" ), ( route ) => route.fulfill( { json: {
        links: 1,
        maxLinks: 100,
        latestSlug: "winter-sale",
        expiresAt: { date: "2027-03-14 08:16:23.000000", timezone: "UTC", timezone_type: 3 }
    } } ) );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        await answer.promise;
        await route.fallback();
    } );

    await goToOptions( page, [ "https://www.example.org/a", "https://www.example.org/b" ] );
    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await page.getByRole( "radio", { name: "A key I already have" } ).check();
    await page.getByRole( "textbox", { name: "Your management key" } ).fill( HELD_KEY );
    await page.getByRole( "button", { name: "Check", exact: true } ).click();
    await summaryOf( page ).getByRole( "button", { name: "Create the 2 links" } ).click();

    await expect( summaryOf( page ).getByRole( "button", { name: "Creating" } ) ).toBeVisible();
    await expect( page.getByRole( "region", { name: "Options" } ) ).toHaveAttribute( "inert" );
    answer.resolve( null );

    await expect( page.getByText( "Your management key was refused" ) ).toHaveCount( 2 );
    await page.getByRole( "button", { name: "Create with a new key" } ).first().click();
    await expect( page.getByRole( "button", { name: "Create with a new key" } ) ).toHaveCount( 1 );
    await page.getByRole( "button", { name: "Create with a new key" } ).click();

    await expect( page.getByText( "One key opens all these links." ) ).toBeVisible();
    expect( creations.map( ( { key, options } ) => ( { key, options } ) ) ).toEqual( [
        { key: HELD_KEY, options: undefined },
        { key: HELD_KEY, options: undefined },
        { key: undefined, options: { apiManagement: true } },
        { key: NEW_KEYS[ 0 ], options: undefined }
    ] );
} );
