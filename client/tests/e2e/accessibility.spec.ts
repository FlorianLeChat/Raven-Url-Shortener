import type { Page } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";
import { test, expect } from "@playwright/test";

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
    await page.route( "**/v1/link/docs", ( route ) => route.fulfill( { json: {
        id: "0193b6a0-0000-7000-8000-000000000000",
        url: "https://www.example.org/guide",
        slug: "docs",
        enabled: true,
        trusted: false,
        reported: false,
        createdAt: { date: "2026-12-06 10:00:00.000000", timezone: "UTC", timezone_type: 3 },
        updatedAt: { date: "2026-12-07 10:00:00.000000", timezone: "UTC", timezone_type: 3 }
    } } ) );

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
