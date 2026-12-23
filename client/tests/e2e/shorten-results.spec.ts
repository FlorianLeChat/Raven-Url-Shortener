import { readFile } from "node:fs/promises";
import type { Page, Download } from "@playwright/test";
import {
    api,
    test,
    expect,
    linkBody,
    goToOptions,
    fulfillError,
    serveCaptcha,
    refuseUnsafeUrl,
    UNSAFE_URL_MESSAGE
} from "./fixtures.js";

const API_KEY = "kY3n0QwV8pZ2rT5uX7aB9cD1eF4gH6jL0mN2oP8qR3s=";
const WEBHOOK_SECRET = "whsec_4f9a1c7e2b8d";

/**
 * Reads the text of a file the page offered to download.
 *
 * @param download Download caught by `page.waitForEvent( "download" )`.
 * @author Claude
 */
const readDownload = async ( download: Download ): Promise<string> => readFile( await download.path(), "utf8" );

/**
 * Line breaks the clipboard of Windows writes, read back as the `\n` the page copied.
 *
 * @author Claude
 */
const WINDOWS_LINE_BREAK = /\r\n/g;

/**
 * Reads the text the page copied to the clipboard.
 *
 * @param page Page of the test, granted the clipboard permissions, which only Chromium knows.
 * @author Claude
 */
const readClipboard = async ( page: Page ): Promise<string> =>
    ( await page.evaluate( () => navigator.clipboard.readText() ) ).replace( WINDOWS_LINE_BREAK, "\n" );

/**
 * Tells whether the page would hold a closing tab with the dialog of the browser.
 *
 * @param page Page of the test.
 * @author Claude
 */
const holdsClosing = ( page: Page ): Promise<boolean> => page.evaluate( () =>
{
    const event = new Event( "beforeunload", { cancelable: true } );

    window.dispatchEvent( event );

    return event.defaultPrevented;
} );

test( "Hands out the created links with their rules, secrets and QR codes, then starts again", async ( { page, context, baseURL, browserName } ) =>
{
    const host = new URL( baseURL ?? "" ).host;
    const canReadClipboard = browserName === "chromium";

    if ( canReadClipboard )
    {
        await context.grantPermissions( [ "clipboard-read", "clipboard-write" ] );
    }

    await page.addInitScript( () =>
    {
        Object.defineProperty( navigator, "canShare", { value: () => true } );
        Object.defineProperty( navigator, "share", {
            value: async ( data: ShareData ) => Reflect.set( window, "shared", data.url )
        } );
    } );
    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const { url } = route.request().postDataJSON() as { url: string };
        const isFirst = url.endsWith( "/guide" );
        const body = isFirst
            ? linkBody( { options: {
                apiKey: API_KEY,
                maxVisits: 100,
                passwordProtected: true,
                webhook: { url: "https://hooks.example.org/", format: "generic", secret: WEBHOOK_SECRET, enabled: true, events: [] }
            } } )
            : linkBody( { url, slug: "report" } );

        await route.fulfill( { status: 201, json: body } );
    } );

    await goToOptions( page, [ "https://www.example.org/guide", "https://docs.example.org/" ] );
    await page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } ).check();
    await page.getByRole( "button", { name: "Create the 2 links" } ).click();

    await expect( page.getByRole( "heading", { level: 1, name: "Thank you! Your links are ready" } ) ).toBeFocused();
    await expect( page.getByText( "Both links are ready and the raven is on watch." ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/shorten$/ );
    await expect( page.getByRole( "list", { name: "Steps" } ).getByRole( "listitem" ).nth( 2 ) )
        .toHaveAttribute( "aria-current", "step" );

    const shortLink = page.getByRole( "link", { name: `${ host }/redirect/docs` } );

    await expect( shortLink ).toHaveAttribute( "href", `${ baseURL }/redirect/docs` );
    await expect( shortLink ).toHaveAttribute( "target", "_blank" );
    await expect( page.getByText( "Password", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "0 / 100 visits" ) ).toBeVisible();
    await expect( page.getByText( "No options" ) ).toBeVisible();

    await expect( page.getByText( "Management keys and webhook secrets are shown only once." ) ).toBeVisible();

    const leaveDialog = page.getByRole( "dialog", { name: "Leave without your keys?" } );
    const title = page.getByRole( "heading", { level: 1, name: "Thank you! Your links are ready" } );

    await page.goBack();
    await expect( leaveDialog ).toBeVisible();
    await expect( leaveDialog.getByRole( "button", { name: "Download and continue" } ) ).toBeFocused();
    await page.keyboard.press( "Escape" );
    await expect( leaveDialog ).toBeHidden();
    await expect( title ).toBeVisible();

    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Legal notice" } ).click();
    await expect( leaveDialog ).toBeVisible();
    await leaveDialog.getByRole( "button", { name: "Stay on this page" } ).click();
    await expect( leaveDialog ).toBeHidden();
    await expect( title ).toBeVisible();

    await page.getByRole( "button", { name: "Shorten more links" } ).click();
    await expect( leaveDialog.getByRole( "button", { name: "Leave without saving" } ) ).toBeVisible();
    await page.keyboard.press( "Escape" );

    expect( await holdsClosing( page ) ).toBe( true );

    const secretsFile = page.waitForEvent( "download" );

    await page.getByRole( "button", { name: "Download the keys (.txt)" } ).click();
    await expect( page.getByRole( "button", { name: "Download again (.txt)" } ) ).toBeVisible();
    await expect( page.getByText( "You saved them. The keys expire in three months." ) ).toBeVisible();
    expect( await holdsClosing( page ) ).toBe( false );
    expect( ( await secretsFile ).suggestedFilename() ).toBe( "raven-links.txt" );
    expect( await readDownload( await secretsFile ) ).toBe( [
        `${ baseURL }/redirect/docs`,
        "Target: https://www.example.org/guide",
        `Management key: ${ API_KEY }`,
        `Webhook secret: ${ WEBHOOK_SECRET }`,
        "",
        `${ baseURL }/redirect/report`,
        "Target: https://docs.example.org/",
        ""
    ].join( "\n" ) );

    await expect( page.getByRole( "button", { name: "Hide the details of docs" } ) ).toHaveAttribute( "aria-expanded", "true" );
    await expect( page.getByText( API_KEY ) ).toBeVisible();
    await expect( page.getByText( WEBHOOK_SECRET ) ).toBeVisible();
    await expect( page.getByRole( "img", { name: `QR code for ${ baseURL }/redirect/docs` } ) ).toBeVisible();

    const manageLink = page.getByRole( "link", { name: "Manage this link: docs (new tab)" } );

    await expect( manageLink ).toHaveAttribute( "href", /\/manage\?link=docs$/ );
    await expect( manageLink ).toHaveAttribute( "target", "_blank" );

    await page.getByRole( "checkbox", { name: "Remember this link and its key on this device" } ).check();
    await expect( page.getByText( "Opens in a new tab, already signed in." ) ).toBeVisible();
    expect( await page.evaluate( () => localStorage.getItem( "raven:remembered-links" ) ) ).toContain( API_KEY );
    await page.getByRole( "checkbox", { name: "Remember this link and its key on this device" } ).uncheck();
    expect( await page.evaluate( () => localStorage.getItem( "raven:remembered-links" ) ) ).toBeNull();

    const qrCode = page.waitForEvent( "download" );

    await page.getByRole( "button", { name: "PNG, 512 px" } ).click();
    expect( ( await qrCode ).suggestedFilename() ).toBe( "raven-docs.png" );

    const docsUrl = encodeURIComponent( `${ baseURL }/redirect/docs` );
    const shareMenu = page.getByRole( "dialog", { name: "Share docs" } );

    await page.getByRole( "listitem" ).filter( { has: shortLink } ).getByRole( "button", { name: "Share" } ).click();
    await expect( shareMenu.getByRole( "link" ) ).toHaveCount( 8 );
    await expect( shareMenu.getByRole( "link", { name: "Bluesky" } ) )
        .toHaveAttribute( "href", `https://bsky.app/intent/compose?text=${ docsUrl }` );
    await expect( shareMenu.getByRole( "link", { name: "Bluesky" } ) ).toHaveAttribute( "target", "_blank" );
    await expect( shareMenu.getByRole( "link", { name: "Email" } ) ).toHaveAttribute( "href", `mailto:?body=${ docsUrl }` );
    await shareMenu.getByRole( "button", { name: "Other apps..." } ).click();
    await expect( shareMenu ).toBeHidden();
    expect( await page.evaluate( () => Reflect.get( window, "shared" ) ) ).toBe( `${ baseURL }/redirect/docs` );

    await page.getByRole( "button", { name: "Copy all links" } ).click();
    await expect( page.getByRole( "button", { name: "Copied" } ) ).toBeVisible();

    if ( canReadClipboard )
    {
        expect( await readClipboard( page ) ).toBe( `${ baseURL }/redirect/docs\n${ baseURL }/redirect/report` );
        await page.getByRole( "button", { name: "Copy: Management key of docs" } ).click();
        expect( await readClipboard( page ) ).toBe( API_KEY );
    }

    await page.getByRole( "button", { name: "Show the details of report" } ).click();
    await expect( page.getByRole( "img", { name: `QR code for ${ baseURL }/redirect/report` } ) ).toBeVisible();

    await page.goBack();
    await expect( page.getByText( "The nest is empty. Enter an address above to start." ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/shorten$/ );
    await page.goForward();
    await expect( page.getByText( "The nest is empty. Enter an address above to start." ) ).toBeVisible();
    await expect( page.getByRole( "list", { name: "Steps" } ).getByRole( "listitem" ).first() )
        .toHaveAttribute( "aria-current", "step" );
} );

test( "Credits Google when Safe Browsing suspects an address, and only then", async ( { page } ) =>
{
    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const { url } = route.request().postDataJSON() as { url: string };

        await ( url.endsWith( "/login" )
            ? refuseUnsafeUrl( route )
            : fulfillError( route, 400, "The request is invalid.", { url: "The address does not answer (error 404)." } ) );
    } );

    await goToOptions( page, [ "https://www.example.org/login", "https://www.example.org/missing" ] );
    await page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } ).check();
    await page.getByRole( "button", { name: "Create the 2 links" } ).click();

    const suspected = page.getByRole( "listitem" ).filter( { hasText: UNSAFE_URL_MESSAGE } );
    const advisory = page.getByRole( "link", { name: "Advisory provided by Google (opens in a new tab)" } );

    await expect( suspected.getByText( "Failed" ) ).toBeVisible();
    await expect( suspected.getByRole( "button", { name: "Fix" } ) ).toBeVisible();
    await expect( advisory ).toHaveCount( 1 );
    await expect( advisory ).toHaveAttribute( "href", "https://developers.google.com/safe-browsing/v4/advisory" );
    await expect( suspected.getByRole( "link", { name: "Report a mistake to Google (opens in a new tab)" } ) ).toBeVisible();
    await expect( suspected.getByRole( "button", { name: "Try again" } ) ).toHaveCount( 0 );
    await suspected.getByRole( "button", { name: "Fix" } ).click();
    await expect( suspected.getByRole( "button", { name: "Try again" } ) ).toBeVisible();
} );

test( "Lets the reader fix and retry the refused addresses, and says so when no link was created", async ( { page, baseURL } ) =>
{
    let isNetworkDown = true;
    let isCaptchaDown = false;

    await serveCaptcha( page );
    await page.route( api( "/v1/captcha" ), async ( route ) =>
    {
        if ( !isCaptchaDown )
        {
            await route.fallback();

            return;
        }

        isCaptchaDown = false;
        await fulfillError( route, 500, "The server failed." );
    } );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const { url, slug } = route.request().postDataJSON() as { url: string; slug?: string };

        if ( url.endsWith( "/missing" ) )
        {
            await fulfillError( route, 400, "The request is invalid.", { url: "The address does not answer (error 404)." } );

            return;
        }

        if ( url.endsWith( "/later" ) && isNetworkDown )
        {
            isNetworkDown = false;
            await route.abort();

            return;
        }

        if ( url.startsWith( baseURL ?? "" ) )
        {
            await fulfillError( route, 418, "The specified URL leads to the URL shortener itself." );

            return;
        }

        await route.fulfill( { status: 201, json: linkBody( { url, slug: slug ?? new URL( url ).pathname.slice( 1 ) } ) } );
    } );

    await goToOptions( page, [ "https://www.example.org/guide", "https://www.example.org/missing", "https://www.example.org/later" ] );
    await page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } ).check();
    await page.getByRole( "button", { name: "Create the 3 links" } ).click();

    await expect( page.getByRole( "heading", { level: 1, name: "Almost. Some of your links are ready" } ) ).toBeFocused();
    await expect( page.getByText( "1 of 3 links created. Fix the others below and try again." ) ).toBeVisible();
    await expect( page.getByText( "This does not affect the other links." ) ).toHaveCount( 2 );

    const refused = page.getByRole( "listitem" ).filter( { hasText: "The address does not answer (error 404)." } );
    const unreachable = page.getByRole( "listitem" ).filter( { hasText: "https://www.example.org/later" } );

    await expect( refused.getByText( "https://www.example.org/missing" ) ).toBeVisible();
    await expect( refused.getByText( "Failed" ) ).toBeVisible();
    await refused.getByRole( "button", { name: "Fix" } ).click();
    await refused.getByRole( "textbox", { name: "Corrected address" } ).fill( "https://www.example.org/found" );
    await refused.getByRole( "textbox", { name: "Corrected slug" } ).fill( "found-it" );
    await refused.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByRole( "link", { name: "https://www.example.org/found" } ) ).toBeVisible();
    await expect( page.getByText( "/found-it" ) ).toBeVisible();

    await expect( unreachable.getByText( "The server could not be reached or did not answer properly. Check your connection, then try again in a moment." ) ).toBeVisible();
    await unreachable.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByText( "All 3 links are ready and the raven is on watch." ) ).toBeVisible();
    await expect( page.getByRole( "heading", { level: 1, name: "Thank you! Your links are ready" } ) ).toBeVisible();
    await expect( page.getByText( "Failed" ) ).toBeHidden();

    isCaptchaDown = true;
    await page.getByRole( "button", { name: "Shorten more links" } ).click();

    const paste = page.getByLabel( "One or more addresses" );

    for ( const address of [ "https://www.example.org/guide", `${ baseURL }/redirect/docs` ] )
    {
        await paste.fill( address );
        await paste.press( "Enter" );
    }

    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await page.getByRole( "button", { name: "Create the 2 links" } ).click();

    await expect( page.getByRole( "heading", { level: 1, name: "Caw... No link was created" } ) ).toBeFocused();
    await expect( page.getByText( "The raven could not create either link. Fix them below and try again." ) ).toBeVisible();
    await expect( page.getByText( "The anti-robot check failed. Try again." ) ).toBeVisible();
    await expect( page.getByText( "The specified URL leads to the URL shortener itself." ) ).toBeVisible();
    await expect( page.getByText( "A short link cannot lead back to this site." ) ).toBeVisible();
    await expect( page.getByText( "418 I'm a teapot" ) ).toBeVisible();
    await expect( page.getByText( "This does not affect the other links." ) ).toBeHidden();

    await page.getByRole( "button", { name: "Try all again" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Almost. Some of your links are ready" } ) ).toBeVisible();
    await expect( page.getByText( "The anti-robot check failed. Try again." ) ).toHaveCount( 0 );
    await expect( page.getByText( "418 I'm a teapot" ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Try all again" } ) ).toHaveCount( 0 );
} );
