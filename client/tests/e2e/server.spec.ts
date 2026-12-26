import { createHash } from "node:crypto";
import { API_URL } from "./environment.js";
import type { Page } from "@playwright/test";
import { api, test, expect, TARGET, linkBody, summaryOf, goToOptions, fulfillError, instanceBody } from "./fixtures.js";

/**
 * Address of the server the reader hosts, under a path as behind a shared reverse proxy.
 *
 * @author Claude
 */
const OWN_SERVER = "https://links.jane.test/raven";

/**
 * Name of that server, as the site shows it and writes it in the short links.
 *
 * @author Claude
 */
const OWN_NAME = "links.jane.test/raven";

/**
 * Management key of the mocked links.
 *
 * @author Claude
 */
const LINK_KEY = "a".repeat( 64 );

/**
 * Answers `GET /v1/instance` of the server the reader hosts, with analytics turned on, which the site must never load.
 *
 * @param page Page of the test.
 * @param initialized Whether the instance is set up.
 * @author Claude
 */
const serveOwnInstance = ( page: Page, initialized = true ) =>
    page.route( `${ OWN_SERVER }/v1/instance`, ( route ) => route.fulfill( { json: {
        ...instanceBody(),
        legal: {
            publisher: "Jane",
            contact: "jane@links.jane.test",
            host: "Jane",
            country: "FR",
            jurisdiction: "Lyon"
        },
        version: "2.0.0",
        initialized,
        analytics: { enabled: true, endpoint: "https://stats.jane.test", projectId: "own", environment: "e2e", respectDnt: false }
    } } ) );

/**
 * Connects the site to the server the reader hosts, from the server page.
 *
 * @param page Page of the test.
 * @author Claude
 */
const connect = async ( page: Page ) =>
{
    await page.goto( "/server", { waitUntil: "networkidle" } );
    await page.getByLabel( "Address of your API" ).fill( `${ OWN_SERVER }/` );
    await page.getByRole( "button", { name: "Connect this site" } ).click();
    await expect( page.getByText( `Connected to ${ OWN_NAME }` ) ).toBeVisible();
};

test( "Refuses an address that is no usable server, connects to a valid one, then goes back to the server of the site", async ( { page } ) =>
{
    let answer: "private" | "page" | "down" = "private";

    await page.route( `${ OWN_SERVER }/v1/instance`, async ( route ) =>
    {
        if ( answer === "private" )
        {
            await fulfillError( route, 403, "The API key is invalid." );
        }
        else if ( answer === "page" )
        {
            await route.fulfill( { contentType: "text/html", body: "<title>Blog</title>" } );
        }
        else
        {
            await route.abort();
        }
    } );
    await page.goto( "/", { waitUntil: "networkidle" } );
    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Your own server" } ).click();
    await expect( page ).toHaveTitle( "Use your own server · Raven Url Shortener" );

    const field = page.getByLabel( "Address of your API" );
    const submit = page.getByRole( "button", { name: "Connect this site" } );

    await submit.click();
    await expect( page.getByText( "Type the address of your API." ) ).toBeVisible();
    await expect( field ).toBeFocused();
    await expect( page.getByRole( "main" ).getByText( new URL( page.url() ).origin ) ).toHaveCount( 2 );

    for ( const [ address, message ] of [
        [ "ftp://links.jane.test", "This is not the address of an API." ],
        [ "https://jane:secret@links.jane.test", "This is not the address of an API." ],
        [ "http://links.jane.test", "The address must start with https://." ],
        [ OWN_SERVER, "This API wants its private key" ]
    ] )
    {
        await field.fill( address );
        await submit.click();
        await expect( page.getByText( message ) ).toBeVisible();
        await expect( field ).toBeFocused();
        await expect( field ).toHaveAttribute( "aria-invalid", "true" );
    }

    answer = "page";
    await submit.click();
    await expect( page.getByText( "not as a Raven API this site can use" ) ).toBeVisible();

    answer = "down";
    await submit.click();
    await expect( page.getByText( "No answer." ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "See the origin to allow" } ) ).toHaveAttribute( "href", "#server-origin" );

    await serveOwnInstance( page );
    await field.fill( OWN_NAME );
    await submit.click();
    await expect( page.getByText( `Connected to ${ OWN_NAME }` ) ).toBeVisible();
    await expect( page.getByRole( "status" ).filter( { hasText: "Connected to" } ) ).toBeFocused();
    await expect( page.getByText( "Version 2.0.0." ).first() ).toBeVisible();
    await expect( page.getByRole( "complementary", { name: "Server in use" } ) ).toHaveCount( 0 );

    await page.getByRole( "main" ).getByRole( "link", { name: "Shorten links" } ).click();

    const banner = page.getByRole( "complementary", { name: "Server in use" } );

    await expect( banner ).toContainText( OWN_NAME );

    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Legal notice" } ).click();
    await expect( page.getByText( "Raven Association" ) ).toBeVisible();
    await expect( page.getByText( "jane@links.jane.test" ) ).toHaveCount( 0 );

    await banner.getByRole( "link", { name: "Change" } ).click();
    await page.getByRole( "button", { name: "Use this site's server" } ).click();
    await expect( page.getByRole( "button", { name: "Use this site's server" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "status" ).filter( { hasText: "You are back on this site's server." } ) ).toBeFocused();
    await expect( page.getByRole( "contentinfo" ).getByText( "1.2.3", { exact: true } ) ).toBeVisible();
    await expect( field ).toHaveValue( "" );
} );

test( "Shortens and manages links on the server of the reader, whose keys never reach the server of the site, and still opens a short link of the site there", async ( { page } ) =>
{
    const siteRequests: string[] = [];
    const link = linkBody( { options: { apiKey: LINK_KEY } } );

    page.on( "request", ( request ) =>
    {
        if ( request.url().startsWith( API_URL ) )
        {
            siteRequests.push( request.url() );
        }
    } );
    await serveOwnInstance( page );
    await page.route( `${ OWN_SERVER }/v1/captcha`, ( route ) => route.fulfill( { json: {
        salt: "raven",
        algorithm: "SHA-256",
        challenge: createHash( "sha256" ).update( "raven0" ).digest( "hex" ),
        maxnumber: 10,
        signature: "test"
    } } ) );
    await page.route( `${ OWN_SERVER }/v1/link`, ( route ) => route.fulfill( { status: 201, json: link } ) );
    await page.route( `${ OWN_SERVER }/v1/link/docs/manage`, ( route ) => route.fulfill( { json: { ...link, trustRequest: null } } ) );
    await page.route( `${ OWN_SERVER }/v1/link/*/statistics?*`, ( route ) => route.fulfill( { json: { total: 4 } } ) );
    await connect( page );
    siteRequests.length = 0;

    await goToOptions( page, [ TARGET ] );
    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await summaryOf( page ).getByRole( "button", { name: /^Create/ } ).click();

    const shortLink = page.getByRole( "link", { name: /redirect\/docs/ } );
    const address = `${ new URL( page.url() ).origin }/redirect/docs?api=${ OWN_NAME }`;

    await expect( shortLink ).toHaveAttribute( "href", address );

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByLabel( "Short link" ).fill( `${ new URL( page.url() ).origin }/redirect/docs` );
    await page.getByLabel( "Management key of the link" ).fill( LINK_KEY );
    await page.getByText( "Remember this link and its key on this device" ).click();
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByText( /^This short link belongs to api\.raven\.test\./ ) ).toBeVisible();

    await page.getByLabel( "Short link" ).fill( address );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByText( `/redirect/docs?api=${ OWN_NAME }` ) ).toBeVisible();
    expect( siteRequests ).toEqual( [] );

    await page.route( api( "/v1/link/*" ), ( route ) => route.fulfill( { json: linkBody() } ) );
    await page.goto( "/redirect/docs" );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();
    await expect( page.getByRole( "note" ) ).toHaveCount( 0 );

    await page.getByRole( "button", { name: "Skip this page next time?" } ).click();
    await expect( page.getByRole( "radio", { name: "Ask me again" } ) ).toBeChecked();

    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await expect( page.getByText( "Remembered on this device" ) ).toBeVisible();
    await page.goto( "/server", { waitUntil: "networkidle" } );
    await page.getByRole( "button", { name: "Use this site's server" } ).click();
    await expect( page.getByRole( "button", { name: "Use this site's server" } ) ).toHaveCount( 0 );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await expect( page.getByText( "Remembered on this device" ) ).toHaveCount( 0 );
} );

test( "Sends an instance that is not set up to its setup page, and says when the chosen server is down", async ( { page } ) =>
{
    await serveOwnInstance( page, false );
    await connect( page );
    await expect( page.getByText( "This instance is not set up yet." ) ).toBeVisible();
    await page.getByRole( "link", { name: "Set the instance up" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Set up the instance" } ) ).toBeVisible();

    await page.route( `${ OWN_SERVER }/v1/instance`, ( route ) => route.abort() );
    await page.goto( "/shorten" );

    const banner = page.getByRole( "complementary", { name: "Server in use" } );

    await expect( banner ).toContainText( `${ OWN_NAME } does not answer` );
    await expect( banner.getByRole( "button", { name: "Try again" } ) ).toBeVisible();
    await banner.getByRole( "link", { name: "Change" } ).click();
    await expect( page.getByText( `${ OWN_NAME } does not answer` ) ).toBeVisible();
    await serveOwnInstance( page );
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByText( `Connected to ${ OWN_NAME }` ) ).toBeVisible();
} );

test( "Opens a link kept on another server behind its warning, whatever that server says and the visitor trusts", async ( { page } ) =>
{
    let status = 200;

    await page.addInitScript( () => localStorage.setItem( "raven:trust", JSON.stringify( { all: true, links: [] } ) ) );
    await serveOwnInstance( page );
    await page.route( `${ OWN_SERVER }/v1/link/*`, ( route ) => ( status === 200
        ? route.fulfill( { json: linkBody( { trusted: true } ) } )
        : fulfillError( route, status, "Call this number to unlock your computer." ) ) );

    await page.goto( `/docs?api=${ OWN_NAME }` );
    await expect( page ).toHaveURL( /\/redirect\/docs\?api=/ );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();
    await expect( page.getByRole( "note" ) ).toContainText( OWN_NAME );
    await expect( page.getByRole( "radio" ) ).toHaveCount( 0 );
    await page.getByRole( "button", { name: "Report this link" } ).click();
    await expect( page.getByText( `go to the administrator of ${ OWN_NAME }.` ) ).toBeVisible();
    await expect( page.locator( "script[data-website-id]" ) ).toHaveCount( 0 );

    status = 410;
    await page.goto( `/redirect/docs?api=${ OWN_NAME }` );
    await expect( page.getByText( `${ OWN_NAME } refuses to open this link` ) ).toBeVisible();
    await expect( page.getByText( "Call this number" ) ).toHaveCount( 0 );

    status = 404;
    await page.goto( `/redirect/docs?api=${ OWN_NAME }` );
    await expect( page.getByText( `${ OWN_NAME } holds no link named docs.` ) ).toBeVisible();

    await page.goto( "/redirect/docs?api=ftp://links.jane.test" );
    await expect( page.getByRole( "heading", { name: "The raven cannot tell where this link is kept" } ) ).toBeVisible();

    await page.goto( `/redirect/docs?api=${ OWN_NAME }` );

    const siteInstance = page.waitForRequest( api( "/v1/instance" ) );

    await page.getByRole( "main" ).getByRole( "link", { name: "Back to the home page" } ).click();
    await siteInstance;
    await expect( page.getByRole( "contentinfo" ).getByText( "1.2.3", { exact: true } ) ).toBeVisible();
} );
