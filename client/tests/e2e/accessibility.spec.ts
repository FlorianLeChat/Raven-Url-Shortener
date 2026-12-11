import type { Page } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";
import { api, test, expect, linkBody, goToOptions, fulfillError, serveCaptcha } from "./fixtures.js";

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
const ROUTES = [ "/", "/shorten", "/legal", "/privacy", "/terms", "/redirect/docs", "/nowhere/at-all" ];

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
const OPTIONS = [ "Password", "Expiry date", "Visit limit", "API management", "Webhook", "MQTT broker" ];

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
 * Audits every page in both themes. Reduced motion is requested first: axe samples the colour an element has
 * at that instant, and a step caught mid `rise` reports a contrast it never ends with. The API answers the link of
 * the redirection page with an untrusted one, so the page stops on its warning.
 *
 * @author Claude
 */
test( "Finds no accessibility violation on any page, in the light and the dark theme", async ( { page } ) =>
{
    await page.route( api( "/v1/link/docs" ), ( route ) => route.fulfill( { json: linkBody( {
        updatedAt: { date: "2026-12-07 10:00:00.000000", timezone: "UTC", timezone_type: 3 }
    } ) } ) );

    for ( const colorScheme of [ "light", "dark" ] as const )
    {
        await page.emulateMedia( { reducedMotion: "reduce", colorScheme } );

        for ( const route of ROUTES )
        {
            await page.goto( route, { waitUntil: "networkidle" } );
            const html = expect( page.locator( "html" ) );

            await ( colorScheme === "dark" ? html : html.not ).toHaveClass( DARK_CLASS );
            await audit( page );
        }
    }
} );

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
