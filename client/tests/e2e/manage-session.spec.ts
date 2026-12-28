import type { Page } from "@playwright/test";
import { api, test, expect, linkBody, pageBody, instanceBody, serveStatistics } from "./fixtures.js";

/**
 * Management key of the mocked link, then administrator key of the mocked instance.
 *
 * @author Claude
 */
const OWNER_KEY = "owner-key-0000000000000000000000000000000=";
const ADMIN_KEY = "admin-key-0000000000000000000000000000000=";

/**
 * Follows a link of the header, through its menu on a phone.
 *
 * @param page Page of the test.
 * @param isMobile Whether the header shows its menu.
 * @param name Name of the link.
 * @author Claude
 */
const follow = async ( page: Page, isMobile: boolean, name: string ): Promise<void> =>
{
    if ( isMobile )
    {
        await page.getByRole( "button", { name: "Open the menu" } ).click();
    }

    await page.getByRole( isMobile ? "dialog" : "navigation", { name: "Main navigation" } ).getByRole( "link", { name } ).click();
};

/**
 * Serves the managed link, then signs its creator in from the page in view.
 *
 * @param page Page of the test.
 * @author Claude
 */
const signInAsOwner = async ( page: Page ): Promise<void> =>
{
    await page.getByLabel( "Short link" ).fill( "docs" );
    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } ) ).toBeVisible();
};

test( "Keeps the creator signed in while they visit another page, and asks for the key again after a reload", async ( { page, isMobile } ) =>
{
    const managed = page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } );
    const settings = page.getByRole( "tab", { name: "Settings" } );

    await page.route( api( "/v1/link/*/manage" ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null } ) } ) );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await signInAsOwner( page );
    await settings.click();
    await expect( page ).toHaveURL( /\/manage\?link=docs&tab=settings$/ );

    await follow( page, isMobile, "Help" );
    await expect( page ).toHaveURL( /\/help$/ );
    await page.getByRole( "link", { name: "Back to link management" } ).click();
    await expect( managed ).toBeVisible();
    await expect( settings ).toHaveAttribute( "aria-selected", "true" );
    await expect( page ).toHaveURL( /\/manage\?link=docs&tab=settings$/ );

    await page.goBack();
    await expect( page.getByRole( "heading", { level: 1, name: "Help" } ) ).toBeVisible();
    await page.goBack();
    await expect( managed ).toBeVisible();

    const stored = await page.evaluate( () => JSON.stringify( [ { ...localStorage }, { ...sessionStorage }, history.state ] ) );

    expect( stored ).not.toContain( OWNER_KEY );

    await page.reload( { waitUntil: "networkidle" } );
    await expect( page.getByLabel( "Short link" ) ).toHaveValue( "docs" );
    await page.getByLabel( "Management key of the link" ).fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( settings ).toHaveAttribute( "aria-selected", "true" );

    await page.getByRole( "button", { name: "Sign out" } ).click();
    await follow( page, isMobile, "Help" );
    await follow( page, isMobile, "Manage a link" );
    await expect( page.getByLabel( "Management key of the link" ) ).toHaveValue( "" );
} );

test( "Tells a server that does not answer from a wrong key, then names the open link and its missing limits", async ( { page } ) =>
{
    let isDown = true;

    await page.route( api( "/v1/link/*/manage" ), async ( route ) =>
    {
        await ( isDown ? route.abort() : route.fulfill( { json: linkBody( { trustRequest: null } ) } ) );
    } );
    await page.goto( "/manage", { waitUntil: "networkidle" } );

    const key = page.getByLabel( "Management key of the link" );

    await page.getByLabel( "Short link" ).fill( "docs" );
    await key.fill( OWNER_KEY );
    await page.getByRole( "button", { name: "Open the link" } ).click();
    await expect( page.getByRole( "alert" ).filter( { hasText: "The server does not answer." } ) ).toBeVisible();
    await expect( key ).not.toHaveAttribute( "aria-invalid", "true" );

    isDown = false;

    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage docs" } ) ).toBeVisible();
    await expect( page ).toHaveTitle( /^Manage docs/ );
    await expect( page.getByText( "Never", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "None", { exact: true } ).first() ).toBeVisible();
} );

test( "Asks before unsaved changes are lost, then keeps the session on the way out", async ( { page, isMobile } ) =>
{
    await page.route( api( "/v1/link/*/manage" ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null } ) } ) );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await signInAsOwner( page );
    await page.getByRole( "tab", { name: "Settings" } ).click();
    await page.getByRole( "textbox", { name: "Target address" } ).fill( "https://www.example.org/other" );
    await follow( page, isMobile, "Help" );
    await page.getByRole( "dialog", { name: "Leave without saving?" } ).getByRole( "button", { name: "Leave without saving" } ).click();
    await expect( page ).toHaveURL( /\/help$/ );
    await follow( page, isMobile, "Manage a link" );
    await expect( page.getByRole( "textbox", { name: "Target address" } ) ).toHaveValue( "https://www.example.org/guide" );
} );

test( "Opens the tab an address names for the administrator, who comes back to the search from another page", async ( { page, isMobile } ) =>
{
    let searches = 0;

    await serveStatistics( page );
    await page.route( `${ api( "/v1/link" ) }?*`, async ( route ) =>
    {
        searches++;
        await route.fulfill( { json: pageBody( [ linkBody() ] ) } );
    } );
    await page.route( api( "/v1/report*" ), ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
    await page.route( api( "/v1/trust-request*" ), ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
    await page.goto( "/manage?tab=reviews", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "tab", { name: "To review" } ) ).toHaveAttribute( "aria-selected", "true" );
    await expect( page ).toHaveURL( /\/manage\?tab=reviews$/ );
    await page.getByRole( "tab", { name: "Links" } ).click();
    await expect( page ).toHaveURL( /\/manage$/ );

    const before = searches;

    await follow( page, isMobile, "Help" );
    await expect( page ).toHaveURL( /\/help$/ );
    await follow( page, isMobile, "Manage a link" );
    await expect( page.getByRole( "searchbox", { name: "Search the links" } ) ).toBeVisible();
    await expect.poll( () => searches ).toBe( before + 1 );
} );

test( "Names the section of the settings in the address, and opens it from there", async ( { page } ) =>
{
    await page.route( `${ api( "/v1/link" ) }?*`, ( route ) => route.fulfill( { json: pageBody( [ linkBody() ] ) } ) );
    await page.route( api( "/v1/report*" ), ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
    await page.route( api( "/v1/trust-request*" ), ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: instanceBody( {}, { admin: true } ) } ) );
    await page.goto( "/manage?tab=settings&section=reports", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "spinbutton", { name: "Days between two requests" } ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/manage\?tab=settings&section=reports$/ );
    await page.getByRole( "tab", { name: "Links" } ).click();
    await expect( page ).toHaveURL( /\/manage$/ );
} );

test( "Keeps the actions on the selected links in view down a long list", async ( { page } ) =>
{
    const links = Array.from( { length: 20 }, ( _, index ) => linkBody( {
        id: `0193b6a0-0000-7000-8000-0000000000${ String( index + 10 ) }`,
        slug: `link-${ String( index + 1 ) }`
    } ) );

    await page.route( `${ api( "/v1/link" ) }?*`, ( route ) => route.fulfill( { json: pageBody( links ) } ) );
    await page.route( api( "/v1/report*" ), ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
    await page.route( api( "/v1/trust-request*" ), ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();

    const last = page.getByRole( "checkbox", { name: "Select link-20" } );

    await last.check();
    await expect( last ).toBeInViewport();
    await expect( page.getByRole( "group", { name: "Actions on the selected links" } ) ).toBeInViewport( { ratio: 1 } );
} );

test( "Starts no tracker while a key is held, and reloads the management page once one started", async ( { page, isMobile } ) =>
{
    const trackers: string[] = [];
    const analytics = {
        enabled: true,
        endpoint: "https://stats.raven.test/",
        projectId: "site",
        environment: "e2e",
        respectDnt: false
    };

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instanceBody(), analytics } } ) );
    await page.route( api( "/v1/link/*/manage" ), ( route ) => route.fulfill( { json: linkBody( { trustRequest: null } ) } ) );
    await page.route( "https://stats.raven.test/**", async ( route ) =>
    {
        trackers.push( new URL( page.url() ).pathname );
        await route.fulfill( { contentType: "text/javascript", body: "" } );
    } );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await signInAsOwner( page );
    await follow( page, isMobile, "Help" );
    await expect( page.getByRole( "searchbox", { name: "Find a question" } ) ).toBeVisible();
    await page.waitForLoadState( "networkidle" );
    expect( trackers ).toEqual( [] );

    await follow( page, isMobile, "Manage a link" );
    await page.getByRole( "button", { name: "Sign out" } ).click();
    await follow( page, isMobile, "Help" );
    await expect.poll( () => trackers ).toEqual( [ "/help" ] );

    const load = page.waitForEvent( "load" );

    await page.goBack();
    await load;
    await expect( page.getByLabel( "Management key of the link" ) ).toBeVisible();
    await expect( page.locator( "script[src*=\"stats.raven.test\"]" ) ).toHaveCount( 0 );
} );
