import { API_URL } from "./environment.js";
import { api, test, expect, instanceBody } from "./fixtures.js";

/**
 * Smallest height WCAG 2.2 accepts for a pointer target, in CSS pixels.
 *
 * @author Claude
 */
const MIN_TARGET_SIZE = 24;

/**
 * Titles of the legal documents the footer links to, in its order.
 *
 * @author Claude
 */
const LEGAL_PAGES = [ "Legal notice", "Terms of use", "Privacy policy" ];

test( "Presents the home page, its header and its footer, then leads to the shortener", async ( { page, isMobile } ) =>
{
    const trackers: string[] = [];
    const analytics = {
        enabled: true,
        endpoint: "https://stats.raven.test/",
        projectId: "site",
        environment: "e2e",
        respectDnt: true
    };

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instanceBody(), analytics } } ) );
    await page.route( "https://stats.raven.test/**", async ( route ) =>
    {
        trackers.push( route.request().url() );
        await route.fulfill( { contentType: "text/javascript", body: "" } );
    } );
    await page.goto( "/", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "Raven Url Shortener" );
    await expect( page.locator( "meta[property=\"og:title\"]" ) ).toHaveAttribute( "content", "Raven Url Shortener" );
    await expect( page.locator( "meta[name=\"description\"]" ) ).toHaveAttribute( "content", /^A self-hosted URL shortener/ );
    await expect( page.getByRole( "link", { name: "Skip to content" } ) ).toHaveAttribute( "href", "#content" );
    await expect( page.getByRole( "heading", { level: 1, name: "Short links watched by a raven, without a single cookie" } ) )
        .toBeVisible();
    await expect( page.getByRole( "heading", { name: "Here's what the raven can do for you" } ) ).toBeVisible();

    const footer = page.getByRole( "contentinfo" );
    const authorLink = footer.getByRole( "link", { name: "Florian Trayon" } );

    await expect( footer.getByText( "All rights reserved." ) ).toBeVisible();
    await expect( footer.getByText( "Version 1.2.3." ) ).toBeVisible();
    expect( trackers ).toEqual( [ "https://stats.raven.test/script.js" ] );

    const masked = await page.evaluate( () =>
    {
        const hook = ( window as unknown as Record<string, ( type: string, payload: object ) => object> ).ravenAnalyticsBeforeSend;

        return hook( "event", {
            url: `${ location.origin }/redirect/docs`,
            referrer: "https://www.linkedin.com/feed/update/1?trk=jane"
        } );
    } );

    expect( masked ).toEqual( { url: `${ new URL( page.url() ).origin }/redirect/[identifier]`, referrer: "https://www.linkedin.com/" } );
    await expect( footer.getByRole( "link", { name: "ALTCHA" } ) ).toHaveCount( 0 );
    await expect( authorLink ).toHaveAttribute( "href", "https://www.florian-trayon.fr/" );
    await expect( authorLink ).toHaveAttribute( "rel", "external noopener noreferrer author" );

    if ( isMobile )
    {
        await page.getByRole( "button", { name: "Open the menu" } ).click();
    }

    const navigation = page.getByRole( isMobile ? "dialog" : "navigation", { name: "Main navigation" } );
    const documentation = navigation.getByRole( "link", { name: "API documentation" } );

    await expect( navigation.getByRole( "link", { name: "Manage a link" } ) ).toHaveAttribute( "href", /manage$/ );
    await expect( documentation ).toHaveAttribute( "href", `${ API_URL }/docs` );
    await expect( documentation ).toHaveAttribute( "target", "_blank" );

    if ( isMobile )
    {
        await page.keyboard.press( "Escape" );
        await expect( navigation ).toBeHidden();
    }

    await page.getByRole( "main" ).getByRole( "link", { name: "Shorten links" } ).click();
    await expect( page ).toHaveURL( /\/shorten$/ );
    await expect( page ).toHaveTitle( "Shorten links · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { level: 1, name: "Shorten links" } ) ).toBeVisible();
    await expect( footer.getByRole( "link", { name: "ALTCHA" } ) ).toHaveAttribute( "target", "_blank" );

    if ( !isMobile )
    {
        await expect( navigation.getByRole( "link", { name: "Shorten links" } ) ).toHaveAttribute( "aria-current", "page" );

        const documentLoad = page.waitForEvent( "load" );

        await navigation.getByRole( "link", { name: "Manage a link" } ).click();
        await documentLoad;
        await expect( page ).toHaveURL( /\/manage$/ );
        await page.waitForLoadState( "networkidle" );
        expect( trackers ).toEqual( [ "https://stats.raven.test/script.js" ] );
    }
} );

test( "Opens each legal document from the footer, under a header that stays in view", async ( { page } ) =>
{
    await page.goto( "/", { waitUntil: "networkidle" } );

    const legalLinks = page.getByRole( "navigation", { name: "Reports and legal links" } );

    for ( const title of LEGAL_PAGES )
    {
        const link = legalLinks.getByRole( "link", { name: title } );

        expect( Math.round( ( await link.boundingBox() )?.height ?? 0 ) ).toBeGreaterThanOrEqual( MIN_TARGET_SIZE );
        await link.click();
        await expect( page.getByRole( "heading", { level: 1, name: title } ) ).toBeVisible();
        await expect( page ).toHaveTitle( `${ title } · Raven Url Shortener` );
        await expect( link ).toHaveAttribute( "aria-current", "page" );
    }

    await expect( page.getByText( "it may load Umami, an open-source audience measurement tool" ) ).toBeVisible();
    await legalLinks.scrollIntoViewIfNeeded();
    await expect( page.getByRole( "banner" ) ).toBeInViewport();

    await page.getByRole( "link", { name: "Raven Url Shortener" } ).click();
    await expect( page ).toHaveTitle( "Raven Url Shortener" );
} );

test( "States in the legal documents what the administrator set, and says what is missing", async ( { page } ) =>
{
    let legal = instanceBody().legal;
    let unvisitedDays = 180;
    const kept = { reportEmailDays: 5, reportDays: 100, trustDays: 200 };
    let isDown = false;

    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        const instance = instanceBody();

        await ( isDown
            ? route.abort()
            : route.fulfill( { json: { ...instance, legal, limits: { ...instance.limits, ...kept, unvisitedDays } } } ) );
    } );

    await page.goto( "/legal" );
    await expect( page.getByText( "Raven Association" ) ).toBeVisible();
    await expect( page.getByText( "Raven Hosting, 1 Nest Street, Paris" ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "contact@raven.test" } ) ).toHaveAttribute( "href", "mailto:contact@raven.test" );
    await page.goto( "/privacy" );
    await expect( page.getByRole( "link", { name: "contact@raven.test" } ) ).toBeVisible();
    await expect( page.getByText( "after 180 days without a visit" ) ).toBeVisible();
    await expect( page.getByText( "keeps the email address for 5 days and the report for 100 days" ) ).toBeVisible();
    await expect( page.getByText( "deletes a reviewed request 200 days after its review" ) ).toBeVisible();
    await expect( page.getByText( "complain to the CNIL" ) ).toBeVisible();
    await page.goto( "/terms" );
    await expect( page.getByText( "The law of this country governs these terms: France" ) ).toBeVisible();
    await expect( page.getByText( "The competent courts of Paris settle" ) ).toBeVisible();
    await expect( page.getByText( "after 180 days without a visit" ) ).toBeVisible();

    legal = { publisher: "Raven Association", contact: "", host: "", country: "", jurisdiction: "" };
    unvisitedDays = 0;

    await page.reload();
    await expect( page.getByText( "The law of this country governs these terms: Not provided yet" ) ).toBeVisible();
    await expect( page.getByText( "The competent courts settle" ) ).toBeVisible();
    await expect( page.getByText( "A link without one stays until its creator or the administrator deletes it." ) ).toBeVisible();
    await page.goto( "/privacy" );
    await expect( page.getByText( "A link without one stays until its creator or the administrator deletes it." ) ).toBeVisible();
    await expect( page.getByText( "the data protection authority of your country" ) ).toBeVisible();
    await page.goto( "/legal" );
    await expect( page.getByText( "Raven Association" ) ).toBeVisible();
    await expect( page.getByText( "Not provided yet" ) ).toHaveCount( 2 );

    isDown = true;

    await page.reload();
    await expect( page.getByText( "The server did not answer. Reload the page to try again." ) ).toHaveCount( 3 );
} );

test( "Shows the error page on an unknown address, then leads back to the home page", async ( { page } ) =>
{
    await page.goto( "/nowhere/at-all", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "This branch is empty · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { level: 1, name: "Caw?! This branch is empty" } ) ).toBeVisible();
    await expect( page.getByText( "/nowhere/at-all", { exact: true } ) ).toBeVisible();

    await page.getByRole( "link", { name: "Back to the home page" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Short links watched by a raven, without a single cookie" } ) )
        .toBeVisible();
} );
