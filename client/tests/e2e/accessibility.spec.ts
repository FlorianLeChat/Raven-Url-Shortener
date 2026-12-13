import type { Page } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";
import { api, test, expect, LINK_ID, linkBody, goToOptions, fulfillError, serveCaptcha, serveStatistics } from "./fixtures.js";

/**
 * Rule sets checked, which are the WCAG levels the site claims to meet. `best-practice` is left out: it mixes
 * preferences with defects, and a check that reports both stops being read.
 *
 * @author Claude
 */
const STANDARDS = [ "wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa" ];

/**
 * Every prerendered page of the site, the warning of the redirection page, and an address no page answers, which
 * shows the error page.
 *
 * @author Claude
 */
const ROUTES = [ "/", "/shorten", "/manage", "/reminder", "/legal", "/privacy", "/terms", "/redirect/docs", "/nowhere/at-all" ];

/**
 * Class the theme script of `app.html` puts on the root element in the dark theme.
 *
 * @author Claude
 */
const DARK_CLASS = /\bdark\b/;

/**
 * Switches of the options step, in their order on the page; each one opens the fields of its section.
 *
 * @author Claude
 */
const OPTIONS = [ "Password", "Expiry date", "Visit limit", "Link management", "Webhook", "MQTT broker" ];

/**
 * Runs axe over the page currently open and expects no violation, each one named with its rule and the
 * number of elements it hits so a failure says what broke without opening the report.
 *
 * @param page Page under test.
 * @author Claude
 */
const audit = async ( page: Page ): Promise<void> =>
{
    const { violations } = await new AxeBuilder( { page } ).withTags( STANDARDS ).analyze();

    expect( violations.map( ( violation ) => `${ violation.id }: ${ violation.nodes.length } element(s)` ) ).toEqual( [] );
};

/**
 * Audits every page, one test per theme: sixteen loads and audits in a single test outlast the 30 second timeout
 * on the CI runners, and Firefox crashes a page kept that long under axe. Reduced motion is requested first: axe
 * samples the colour an element has at that instant, and a step caught mid `rise` reports a contrast it never ends
 * with. The API answers the link of the redirection page with an untrusted one, so the page stops on its warning.
 *
 * @author Claude
 */
for ( const colorScheme of [ "light", "dark" ] as const )
{
    test( `Finds no accessibility violation on any page, in the ${ colorScheme } theme`, async ( { page } ) =>
    {
        await page.route( api( "/v1/link/docs" ), ( route ) => route.fulfill( { json: linkBody( {
            updatedAt: { date: "2026-12-07 10:00:00.000000", timezone: "UTC", timezone_type: 3 }
        } ) } ) );
        await page.emulateMedia( { reducedMotion: "reduce", colorScheme } );

        for ( const route of ROUTES )
        {
            await page.goto( route, { waitUntil: "networkidle" } );
            const html = expect( page.locator( "html" ) );

            await ( colorScheme === "dark" ? html : html.not ).toHaveClass( DARK_CLASS );
            await audit( page );
        }
    } );
}

/**
 * Audits the steps of the shortener the prerendered pages never show: the options with every section open and its
 * problems on screen, then the results holding a created link with its secrets and a refused one.
 *
 * @author Claude
 */
test( "Finds no accessibility violation in the options and the results of the shortener, in both themes", async ( { page } ) =>
{
    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const { url } = route.request().postDataJSON() as { url: string };

        if ( url.endsWith( "/missing" ) )
        {
            await fulfillError( route, 400, "The request is invalid.", { url: "The address does not answer (error 404)." } );

            return;
        }

        await route.fulfill( { status: 201, json: linkBody( { options: { apiKey: "kY3n0QwV8pZ2rT5uX7aB9cD1eF4gH6jL0mN2oP8qR3s=" } } ) } );
    } );

    for ( const colorScheme of [ "light", "dark" ] as const )
    {
        await page.emulateMedia( { reducedMotion: "reduce", colorScheme } );
        await goToOptions( page, [ "https://www.example.org/guide", "https://www.example.org/missing" ] );
        await page.getByRole( "button", { name: "Webhook and MQTT broker Advanced" } ).click();

        for ( const option of OPTIONS )
        {
            await page.getByRole( "checkbox", { name: option, exact: true } ).press( "Space" );
        }

        await page.getByRole( "textbox", { name: "HTTPS address" } ).fill( "http://hooks.example.org" );
        await audit( page );

        for ( const option of OPTIONS.slice( 0, 2 ) )
        {
            await page.getByRole( "checkbox", { name: option, exact: true } ).press( "Space" );
        }

        await page.getByRole( "textbox", { name: "HTTPS address" } ).fill( "https://hooks.example.org" );
        await page.getByRole( "textbox", { name: "Broker address" } ).fill( "mqtts://broker.example.org" );
        await page.getByRole( "textbox", { name: "Topic" } ).fill( "raven" );
        await page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } ).check();
        await page.getByRole( "button", { name: "Create the 2 links" } ).click();
        await expect( page.getByText( "1 of 2 links created. Fix the others below and try again." ) ).toBeVisible();
        await audit( page );
    }
} );

/**
 * Audits the screens of the management page its prerendered sign-in never shows: the search of the administrator
 * with a page of results and the statistics of the instance, then a link opened with the key just issued by a
 * rotation and a pending trust request. Playwright's Firefox crashes its page while axe audits these screens once the
 * worker ran it before (`Page crashed`, no violation reported), so the other engines audit them and Firefox runs the
 * management spec alone.
 *
 * @author Claude
 */
test( "Finds no accessibility violation in the search and the management of a link, in both themes", async ( { page, browserName } ) =>
{
    test.skip( browserName === "firefox", "Firefox crashes its page under axe on these screens" );

    const trustRequest = {
        id: "0193b6a0-0000-7000-8000-00000000aaaa",
        reason: "My own documentation, linked from my website.",
        status: "pending",
        reviewedAt: null,
        createdAt: { date: "2026-12-11 10:00:00.000000", timezone: "UTC", timezone_type: 3 }
    };

    await serveStatistics( page );
    await page.route( `${ api( "/v1/link" ) }?*`, ( route ) => route.fulfill( { json: {
        items: [ linkBody(), linkBody( { id: "0193b6a0-0000-7000-8000-00000000bbbb", slug: "off", enabled: false } ) ],
        total: 2,
        page: 1,
        pageSize: 20
    } } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/manage` ), ( route ) => route.fulfill( { json: linkBody( {
        trustRequest,
        options: { maxVisits: 50, visits: 3, passwordProtected: true }
    } ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/api-key/rotate` ), ( route ) => route.fulfill( { json: linkBody( {
        options: { apiKey: "kY3n0QwV8pZ2rT5uX7aB9cD1eF4gH6jL0mN2oP8qR3s=" }
    } ) } ) );

    for ( const colorScheme of [ "light", "dark" ] as const )
    {
        await page.emulateMedia( { reducedMotion: "reduce", colorScheme } );
        await page.goto( "/manage", { waitUntil: "networkidle" } );
        await page.getByText( "I run this instance" ).click();
        await page.getByRole( "textbox", { name: "Administrator API key" } ).fill( "admin-key" );
        await page.getByRole( "button", { name: "Open the links" } ).click();
        await expect( page.getByText( "2 links" ) ).toBeVisible();
        await audit( page );

        await page.getByRole( "tab", { name: "Instance" } ).click();
        await expect( page.getByText( "Reports: 1 · Trust: 2" ) ).toBeVisible();
        await audit( page );
        await page.getByRole( "tab", { name: "Links" } ).click();

        await page.getByRole( "button", { name: "Manage docs" } ).click();
        await page.getByRole( "tab", { name: "Overview" } ).click();
        await audit( page );
        await page.getByRole( "tab", { name: "Settings" } ).click();
        await page.getByRole( "button", { name: "Replace the key" } ).click();
        await expect( page.getByText( "The new API key is shown only once." ) ).toBeVisible();
        await audit( page );
        await page.getByRole( "tab", { name: "Statistics" } ).click();
        await expect( page.getByText( "Busiest day" ) ).toBeVisible();
        await audit( page );
    }
} );
