import { API_URL } from "./environment.js";
import { api, test, expect, instanceBody } from "./fixtures.js";

/**
 * Smallest height WCAG 2.2 accepts for a pointer target, in CSS pixels.
 *
 * @author Claude
 */
const MIN_TARGET_SIZE = 24;

/**
 * Legal documents the footer links to, in its order: the short name of the link, then the title of the page.
 *
 * @author Claude
 */
const LEGAL_PAGES = [ [ "Legal notice", "Legal notice" ], [ "Terms", "Terms of use" ], [ "Privacy", "Privacy policy" ] ];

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
    await expect( page.getByText( "No ads.", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "heading", { level: 1, name: "Short links watched by a raven, without a single cookie" } ) )
        .toBeVisible();
    await expect( page.getByRole( "heading", { name: "The raven's talents" } ) ).toBeVisible();

    const footer = page.getByRole( "contentinfo" );
    const sourceLink = footer.getByRole( "link", { name: "Source code (opens in a new tab)" } );
    const authorLink = footer.getByRole( "link", { name: "Florian Trayon (opens in a new tab)" } );

    await expect( footer.getByText( "Made with ❤️ by Florian Trayon" ) ).toContainText( `© ${ new Date().getFullYear() }` );
    await expect( footer.getByText( "1.2.3", { exact: true } ) ).toBeVisible();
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
    await expect( sourceLink ).toHaveAttribute( "href", "https://github.com/FlorianLeChat/Raven-Url-Shortener" );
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

    const field = page.getByLabel( "One or more addresses" );

    await field.fill( "example.org/one example.org/two" );
    await field.press( "Enter" );
    await expect( page ).toHaveURL( /\/shorten$/ );
    await expect( page ).toHaveTitle( "Shorten links · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { level: 1, name: "Shorten links" } ) ).toBeVisible();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://example.org/one" );
    await expect( page.getByLabel( "Address 2", { exact: true } ) ).toHaveValue( "https://example.org/two" );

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

test( "Keeps the header on one row, its five controls included, on the narrowest phones", async ( { page } ) =>
{
    for ( const width of [ 320, 375, 412 ] )
    {
        await page.setViewportSize( { width, height: 700 } );
        await page.goto( "/", { waitUntil: "networkidle" } );

        const box = await page.getByRole( "banner" ).boundingBox();

        expect( box?.height ).toBeLessThan( 60 );
    }
} );

test( "Opens each legal document from the footer, under a header that stays in view", async ( { page } ) =>
{
    await page.goto( "/", { waitUntil: "networkidle" } );

    const legalLinks = page.getByRole( "navigation", { name: "Footer links" } );

    for ( const [ name, title ] of LEGAL_PAGES )
    {
        const link = legalLinks.getByRole( "link", { name, exact: true } );

        expect( Math.round( ( await link.boundingBox() )?.height ?? 0 ) ).toBeGreaterThanOrEqual( MIN_TARGET_SIZE );
        await link.click();
        await expect( page.getByRole( "heading", { level: 1, name: title } ) ).toBeVisible();
        await expect( page ).toHaveTitle( `${ title } · Raven Url Shortener` );
        await expect( link ).toHaveAttribute( "aria-current", "page" );
        await expect( page.getByRole( "main" ).getByRole( "link", { name: /^Back to/ } ) ).toHaveCount( 0 );
    }

    await expect( page.getByText( "it may load Umami, an open-source audience measurement tool" ) ).toBeVisible();
    await legalLinks.scrollIntoViewIfNeeded();
    await expect( page.getByRole( "banner" ) ).toBeInViewport();

    await page.getByRole( "link", { name: "Raven Url Shortener" } ).click();
    await expect( page ).toHaveTitle( "Raven Url Shortener" );
} );

test( "Folds the index of a legal document on a phone, and leads to the section chosen in it", async ( { page, isMobile } ) =>
{
    await page.goto( "/terms", { waitUntil: "networkidle" } );

    const index = page.getByRole( "navigation", { name: "On this page" } );
    const toggle = index.getByRole( "button", { name: "On this page" } );
    const entry = index.getByRole( "link", { name: "Moderation" } );

    if ( isMobile )
    {
        await expect( entry ).toBeHidden();
        await toggle.click();
        await expect( toggle ).toHaveAttribute( "aria-expanded", "true" );
    }

    await entry.click();
    await expect( page ).toHaveURL( /#/ );
    await expect( page.getByRole( "heading", { name: "Moderation" } ) ).toBeInViewport();
    await expect( entry ).toBeVisible( { visible: !isMobile } );
} );

test( "Answers the questions of the visitors and the creators, with the durations and the contact of the instance", async ( { page } ) =>
{
    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        const instance = instanceBody();

        await route.fulfill( { json: { ...instance, limits: { ...instance.limits, unvisitedDays: 0 } } } );
    } );
    await page.goto( "/", { waitUntil: "networkidle" } );
    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Help", exact: true } ).click();
    await expect( page ).toHaveTitle( "Help · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { level: 1, name: "Help" } ) ).toBeVisible();

    const expiredKey = page.getByText( "It works for 3 months. After that, you have 30 days to replace it" );

    await expect( expiredKey ).toBeHidden();
    await page.getByRole( "button", { name: "My management key has expired" } ).click();
    await expect( expiredKey ).toBeVisible();
    await page.getByRole( "button", { name: "My management key has expired" } ).click();
    await expect( expiredKey ).toBeHidden();
    await page.getByRole( "button", { name: "How long links last" } ).click();
    await expect( page.getByText( "A link without one stays until its creator or the administrator deletes it." ) ).toBeVisible();
    await expect( page.getByRole( "main" ).getByRole( "link", { name: "contact@raven.test" } ) ).toBeVisible();

    await expect( page.getByRole( "region", { name: "You opened a short link" } ).getByRole( "heading", { level: 3 } ) ).toHaveCount( 4 );
    await expect( page.getByRole( "region", { name: "You created a link" } ).getByRole( "heading", { level: 3 } ) ).toHaveCount( 8 );
    await expect( page.getByRole( "region", { name: "For administrators" } ).getByRole( "heading", { level: 3 } ) ).toHaveCount( 6 );

    await page.getByRole( "button", { name: "Manage my links with an AI assistant" } ).click();
    await expect( page.getByRole( "code" ).getByText( `${ API_URL }/v1/mcp`, { exact: true } ).first() ).toBeVisible();
    await expect( page.getByText( `claude mcp add --transport http raven ${ API_URL }/v1/mcp` ) ).toBeVisible();
    await expect( page.getByRole( "code" ).filter( { hasText: "mcpServers" } ) ).toHaveText( `{ "mcpServers": { "raven": { "type": "http", "url": "${ API_URL }/v1/mcp" } } }` );

    for ( const name of [ "Copy the address", "Copy the command", "Copy the configuration" ] )
    {
        await expect( page.getByRole( "button", { name } ) ).toBeVisible();
    }

    await page.getByRole( "button", { name: "Report a dangerous link" } ).click();
    await page.getByRole( "main" ).getByRole( "link", { name: "Report a link" } ).click();
    await expect( page ).toHaveURL( /\/report$/ );

    await page.goto( "/help#lost-key", { waitUntil: "networkidle" } );
    await expect( page.getByRole( "button", { name: "I lost my management key" } ) ).toBeInViewport();
    await expect( page.getByText( "Nobody can show it again. If this device remembers the link" ) ).toBeVisible();
} );

test( "Finds a question of the help by its words, without their accents or their order, and says when none matches", async ( { page } ) =>
{
    await page.goto( "/help", { waitUntil: "networkidle" } );

    const search = page.getByRole( "searchbox", { name: "Find a question" } );
    const questions = page.locator( "article button[aria-expanded]" );
    const total = await questions.count();

    await search.fill( "KÉY  lost" );
    await expect( page.getByRole( "heading", { level: 3, name: "I lost my management key" } ) ).toBeVisible();
    expect( await questions.count() ).toBeLessThan( total );
    await expect( page.getByText( "Nobody can show it again. If this device remembers the link" ) ).toBeVisible();
    await expect( page.getByText( /^Questions found: \d+\.$/ ) ).toBeAttached();

    for ( const [ words, title ] of [ [ "scam", "Report a dangerous link" ], [ "edit", "Change or delete my link" ], [ "forgot key", "I lost my management key" ], [ "cursor", "Manage my links with an AI assistant" ] ] )
    {
        await search.fill( words );
        await expect( page.getByRole( "heading", { level: 3, name: title } ) ).toBeVisible();
    }

    await search.fill( "submarine" );
    await expect( page.getByRole( "paragraph" ).filter( { hasText: "No question matches \"submarine\"." } ) ).toBeVisible();
    await expect( questions ).toHaveCount( 0 );
    await page.getByRole( "button", { name: "Show every question" } ).click();
    await expect( search ).toBeFocused();
    await expect( questions ).toHaveCount( total );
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
    await expect( page.getByText( "Applicable law: France" ) ).toBeVisible();
    await expect( page.getByText( "The competent courts of Paris settle" ) ).toBeVisible();
    await expect( page.getByText( "after 180 days without a visit" ) ).toBeVisible();

    legal = { publisher: "Raven Association", contact: "", host: "", country: "", jurisdiction: "" };
    unvisitedDays = 0;

    await page.reload();
    await expect( page.getByText( "Applicable law: Not provided yet" ) ).toBeVisible();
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
    await expect( page.getByText( "Unavailable for now" ) ).toHaveCount( 3 );
    isDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByText( "Raven Association" ) ).toBeVisible();
    await expect( page.getByText( /^The server does not answer/ ) ).toHaveCount( 0 );
} );

test( "Repeats what the administrator declares of the personal data, on the home page and in the privacy policy", async ( { page } ) =>
{
    let privacy = { ...instanceBody().privacy, hostedInEurope: true, gdpr: true };

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instanceBody(), privacy } } ) );
    await page.goto( "/" );
    await expect( page.getByText(
        "No ads and no tracking of visitors. The data is hosted in Europe. The data is processed in compliance with the GDPR."
    ) ).toBeVisible();
    await page.goto( "/privacy" );
    await expect( page.getByText( "The data is hosted in Europe." ) ).toBeVisible();
    await expect( page.getByText( "The GDPR lets you access" ) ).toBeVisible();
    await expect( page.getByText( "article 6.1.f of the GDPR" ) ).toBeVisible();
    await expect( page.getByText( "with the last part of the IP address removed" ) ).toBeVisible();

    privacy = { hostedInEurope: false, gdpr: false, fullIpAddresses: true, logMasking: "none" };

    await page.reload();
    await expect( page.getByText( "with the whole IP address" ) ).toBeVisible();
    await expect( page.getByText( "The server logs hold your IP address apart from these statistics." ) ).toBeVisible();
    await expect( page.getByText( "Passwords and keys stay masked." ) ).toBeVisible();
    await expect( page.getByText( "The law of your country may let you access" ) ).toBeVisible();
    await expect( page.getByText( "GDPR" ) ).toHaveCount( 0 );
    await expect( page.getByText( "in Europe" ) ).toHaveCount( 0 );

    privacy = { ...privacy, logMasking: "partial" };

    await page.reload();
    await expect( page.getByText( "These logs may also hold in full the email addresses sent to the server." ) ).toBeVisible();
    await page.goto( "/" );
    await expect( page.getByText( "No ads.", { exact: true } ) ).toBeVisible();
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

test( "Leaves the AI assistants out of the help while the instance is closed to them", async ( { page } ) =>
{
    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: instanceBody( { mcp: false } ) } ) );
    await page.goto( "/help", { waitUntil: "networkidle" } );

    await expect( page.getByRole( "button", { name: "My management key has expired" } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Manage my links with an AI assistant" } ) ).toHaveCount( 0 );
} );

test( "Names the AI assistants on the home page only while the instance is open to them", async ( { page } ) =>
{
    await page.goto( "/", { waitUntil: "networkidle" } );
    await expect( page.getByRole( "heading", { name: "API and AI assistants" } ) ).toBeVisible();
    await page.getByRole( "link", { name: "Connect an assistant" } ).click();
    await expect( page ).toHaveURL( /\/help#assistant$/ );
    await expect( page.getByRole( "button", { name: "Copy the address" } ) ).toBeInViewport();

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: instanceBody( { mcp: false } ) } ) );
    await page.goto( "/", { waitUntil: "networkidle" } );
    await expect( page.getByRole( "heading", { name: "API, webhooks and MQTT" } ) ).toBeVisible();
    await expect( page.getByRole( "heading", { name: "API and AI assistants" } ) ).toHaveCount( 0 );
} );

test( "Describes the site to the language models in llms.txt, with links that open", async ( { request } ) =>
{
    const response = await request.get( "/llms.txt" );
    const summary = await response.text();

    expect( response.ok() ).toBe( true );
    expect( response.headers()[ "content-type" ] ).toContain( "text/plain" );
    expect( summary ).toContain( `(${ API_URL }/v1/mcp)` );
    expect( summary ).toContain( `(${ API_URL }/docs)` );

    const pages = [ ...summary.matchAll( /\]\(([a-z]+)\)/g ) ].map( ( [ , path ] ) => path );

    expect( pages ).toHaveLength( 6 );

    for ( const path of pages )
    {
        expect( ( await request.get( `/${ path }` ) ).ok() ).toBe( true );
    }
} );
