import type { Route } from "@playwright/test";
import { api, test, expect, TARGET, LINK_ID, linkBody, serveTarget, fulfillError, serveCaptcha } from "./fixtures.js";

/**
 * Identifier the API gives the link of a request, taken from the last segment of its address.
 *
 * @param route Intercepted `GET /v1/link/{identifier}` request.
 * @author Claude
 */
const identifierOf = ( route: Route ): string => new URL( route.request().url() ).pathname.split( "/" ).pop() ?? "";

test( "Follows a bare short link through the warning, reports it, then remembers the trust given to one link or to all until the visitor forgets it", async ( { page, baseURL } ) =>
{
    const reports: unknown[] = [];
    const referrers: ( string | null )[] = [];

    await serveTarget( page );
    await serveCaptcha( page );
    await page.route( api( "/v1/link/*" ), async ( route ) =>
    {
        const identifier = identifierOf( route );

        referrers.push( new URL( route.request().url() ).searchParams.get( "referrer" ) );

        const isFirstLink = identifier === "docs" || identifier === LINK_ID;
        const otherLink = { id: `0193b6a0-0000-7000-8000-00000000${ identifier.padStart( 4, "0" ) }`, slug: identifier };

        await route.fulfill( { json: linkBody( isFirstLink ? {} : otherLink ) } );
    } );
    await page.route( api( `/v1/link/${ LINK_ID }/report` ), async ( route ) =>
    {
        const body = route.request().postDataJSON() as { email?: string };

        reports.push( body );

        if ( body.email !== undefined )
        {
            await fulfillError( route, 400, "The request is invalid.", { email: "The domain of this email address cannot receive mail." } );

            return;
        }

        await route.fulfill( { status: 201, json: {} } );
    } );

    await page.goto( "/docs", { referer: "https://www.linkedin.com/feed/update/1" } );
    await expect( page ).toHaveURL( /\/redirect\/docs$/ );
    await expect( page ).toHaveTitle( "Before you go · Raven Url Shortener" );
    expect( referrers[ 0 ] ).toBe( "www.linkedin.com" );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();

    const destination = page.getByRole( "region", { name: "This link leads to" } );

    await expect( destination.getByText( "www.example.org", { exact: true } ) ).toBeVisible();
    await expect( destination.getByText( TARGET ) ).toBeVisible();
    await expect( destination.getByText( "Updated" ) ).toHaveCount( 0 );
    await expect( destination.getByText( "6 Dec 2026, 10:00" ) ).toBeVisible();

    const trustToggle = page.getByRole( "button", { name: "Skip this page next time?" } );

    await expect( page.getByRole( "radio", { name: "Ask me again" } ) ).toBeHidden();
    await trustToggle.click();

    await expect( page.getByRole( "radio", { name: "Ask me again" } ) ).toBeChecked();
    await expect( page.getByRole( "button", { name: "Continue to www.example.org" } ) ).toBeInViewport( { ratio: 1 } );
    await expect( page.getByRole( "link", { name: "Don't open it" } ) ).toHaveAttribute( "href", /\/$|^\.\.?$/ );

    const reportToggle = page.getByRole( "button", { name: "Report this link" } );

    await reportToggle.click();
    await expect( reportToggle ).toHaveAttribute( "aria-expanded", "true" );

    const reason = page.getByLabel( "What is wrong with this link?" );
    const send = page.getByRole( "button", { name: "Send the report" } );

    await expect( reason ).toBeFocused();
    await expect( page.getByRole( "heading", { level: 2, name: "Report this link" } ) ).toBeInViewport();
    await reason.fill( "Phishing" );
    await send.click();
    await expect( reason ).toBeFocused();
    await expect( reason ).toHaveAttribute( "aria-invalid", "true" );
    await reason.fill( "The page copies the login form of my bank." );
    await page.getByLabel( "Your email address (optional)" ).fill( "jane@example.invalid" );
    await send.click();
    await expect( page.getByRole( "checkbox", { name: /^I agree that my address is kept/ } ) ).toBeFocused();
    expect( reports ).toEqual( [] );
    await page.getByText( "I agree that my address is kept until 30 days after the review" ).click();
    await send.click();
    await expect( page.getByText( "The domain of this email address cannot receive mail." ) ).toBeVisible();

    await page.getByLabel( "Your email address (optional)" ).fill( "" );
    await send.click();
    await expect( page.getByRole( "heading", { name: "Report sent" } ) ).toBeVisible();
    await expect( page.getByRole( "status" ).filter( { hasText: "An administrator will review it." } ) ).toBeVisible();
    await expect( page.getByText( "You reported this link, so this page no longer takes you there." ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Continue to www.example.org" } ) ).toHaveCount( 0 );
    expect( reports ).toEqual( [
        expect.objectContaining( { reason: "The page copies the login form of my bank.", email: "jane@example.invalid" } ),
        expect.not.objectContaining( { email: expect.anything() as unknown } )
    ] );

    await page.setContent( `<iframe title="Framing site" src="${ baseURL ?? "" }/redirect/docs"></iframe>` );

    const framed = page.getByTitle( "Framing site" ).contentFrame();

    await expect( framed.getByRole( "alert" ) ).toContainText( "This page is shown inside another site." );
    await expect( framed.getByRole( "link", { name: "Open in a new tab" } ) ).toHaveAttribute( "target", "_blank" );
    await expect( framed.getByRole( "button", { name: "Continue to www.example.org" } ) ).toHaveCount( 0 );

    await page.goto( "/redirect/docs" );

    await trustToggle.click();

    await page.getByText( "Trust this link", { exact: true } ).click();
    await trustToggle.click();
    await expect( page.getByText( "Your choice: Trust this link." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Continue to www.example.org" } ).click();
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/docs" );
    await expect( page ).toHaveURL( TARGET );
    await page.goto( `/redirect/${ LINK_ID }` );
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/1" );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();

    await trustToggle.click();

    const undo = page.getByRole( "region", { name: "This link leads to" } ).getByRole( "link", { name: "Links you trust" } );

    await expect( undo ).toHaveCount( 0 );
    await page.getByText( "Trust every link", { exact: true } ).click();
    await undo.click();
    await page.getByRole( "link", { name: "Back to the short link" } ).click();
    await expect( page ).toHaveURL( /\/redirect\/1$/ );
    await trustToggle.click();
    await page.getByText( "Trust every link", { exact: true } ).click();
    await page.getByRole( "button", { name: "Continue to www.example.org" } ).click();
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/2" );
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/", { waitUntil: "networkidle" } );
    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Links you trust" } ).click();
    await expect( page.getByRole( "heading", { level: 2, name: "Links you trust" } ) ).toBeInViewport();
    await expect( page.getByText( "These short links open without the warning page, in this browser." ) ).toBeVisible();
    await page.getByRole( "button", { name: "Forget: every short link" } ).click();
    await page.getByRole( "button", { name: "Forget: docs" } ).click();
    await expect( page.getByText( "You trust no link in this browser: the warning page shows before each one." ) ).toBeFocused();

    await page.goto( "/redirect/docs" );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();
} );

test( "Asks the password of a protected link and shows the refusals of the API", async ( { page } ) =>
{
    await serveTarget( page );
    await page.route( api( "/v1/link/secret" ), async ( route ) =>
    {
        const authorization = await route.request().headerValue( "Authorization" );

        switch ( authorization )
        {
            case null:
                await fulfillError( route, 401, "A password is required." );
                break;
            case "Password right-password":
                await route.fulfill( { json: linkBody( { trusted: true } ) } );
                break;
            case "Password guess-10":
                await fulfillError( route, 429, "Too many wrong passwords. Try again in 15 minutes." );
                break;
            default:
                await fulfillError( route, 403, "The password you provided for the shortcut link is invalid." );
        }
    } );

    await page.goto( "/redirect/secret" );
    await expect( page.getByRole( "heading", { name: "The raven guards the door. This link is protected by a password" } ) ).toBeVisible();
    await expect( page ).toHaveTitle( "This link is protected by a password · Raven Url Shortener" );

    const field = page.getByLabel( "Password", { exact: true } );
    const unlock = page.getByRole( "button", { name: "Unlock the link" } );

    await unlock.click();
    await expect( page.getByText( "Type the password to unlock the link." ) ).toBeVisible();
    await expect( field ).toBeFocused();
    await field.fill( "wrong-password" );
    await unlock.click();
    await expect( page.getByText( "The password you provided for the shortcut link is invalid." ) ).toBeVisible();
    await expect( field ).toHaveAttribute( "aria-invalid", "true" );
    await expect( field ).toBeFocused();

    await field.fill( "guess-10" );
    await unlock.click();
    await expect( page.getByText( "Too many wrong passwords. Try again in 15 minutes." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Show the password" } ).click();
    await expect( field ).toHaveAttribute( "type", "text" );
    await field.fill( "right-password" );
    await unlock.click();
    await expect( page ).toHaveURL( TARGET );
} );

test( "Explains on the page why a link cannot be followed, and tries again after a network failure", async ( { page } ) =>
{
    let isServerDown = true;

    await serveTarget( page );
    await page.route( api( "/v1/link/*" ), async ( route ) =>
    {
        switch ( identifierOf( route ) )
        {
            case "missing":
                await fulfillError( route, 404, "The requested resource was not found." );
                break;
            case "off":
                await fulfillError( route, 403, "This short link was disabled by its owner or by an administrator." );
                break;
            case "flagged":
                await fulfillError( route, 403, "This short link was reported and is waiting for an administrator to review it." );
                break;
            case "old":
                await fulfillError( route, 410, "This short link has expired." );
                break;
            case "broken":
                await fulfillError( route, 500, "An internal error occurred." );
                break;
            case "script":
                await route.fulfill( { json: linkBody( { url: "javascript:alert(1)" } ) } );
                break;
            default:
                if ( isServerDown )
                {
                    await route.abort();
                    break;
                }

                await route.fulfill( { json: linkBody( { trusted: true } ) } );
        }
    } );

    await page.goto( "/redirect/missing" );
    await expect( page.getByRole( "heading", { name: "Caw?! This short link does not exist" } ) ).toBeVisible();
    await expect( page ).toHaveTitle( "This short link does not exist · Raven Url Shortener" );
    await expect( page.getByRole( "main" ).getByText( "missing", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "Back to the home page" } ) ).toBeVisible();

    await page.goto( "/redirect/off" );
    await expect( page.getByRole( "heading", { name: "This link is closed" } ) ).toBeVisible();
    await expect( page.getByText( "This short link was disabled by its owner or by an administrator." ) ).toBeVisible();
    await expect( page.getByText( "Ask the person who sent it to you for a new link." ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "Is this your link? Manage it" } ) ).toHaveAttribute( "href", /\/manage\?link=off$/ );

    await page.goto( "/redirect/flagged" );
    await expect( page.getByText( "This short link was reported and is waiting for an administrator" ) ).toBeVisible();

    await page.goto( "/redirect/old" );
    await expect( page.getByRole( "heading", { name: "This link is closed" } ) ).toBeVisible();
    await expect( page.getByText( "This short link has expired." ) ).toBeVisible();

    await page.goto( "/redirect/broken" );
    await expect( page.getByRole( "heading", { name: "The raven could not check this link" } ) ).toBeVisible();
    await expect( page.getByText( "An internal error occurred." ) ).toBeVisible();

    await page.goto( "/redirect/script" );
    await expect( page.getByRole( "heading", { name: "This link cannot be opened" } ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "javascript" } ) ).toHaveCount( 0 );

    await page.goto( "/redirect/back-soon" );
    await expect( page.getByRole( "heading", { name: "The raven could not reach the server" } ) ).toBeVisible();

    await expect( page.getByRole( "link", { name: "Back to the home page" } ) ).toBeVisible();

    isServerDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page ).toHaveURL( TARGET );
} );

test( "Reports a link by its name from the report page, without opening it, and sends one of another server to its own page", async ( { page, baseURL } ) =>
{
    const reports: string[] = [];

    await serveCaptcha( page );
    await page.route( api( "/v1/link/*/report" ), async ( route ) =>
    {
        const identifier = new URL( route.request().url() ).pathname.split( "/" ).at( -2 ) ?? "";

        reports.push( identifier );

        if ( identifier === "unknown" )
        {
            await fulfillError( route, 404, "This short link does not exist." );

            return;
        }

        await route.fulfill( { status: 201, json: {} } );
    } );

    await page.goto( "/", { waitUntil: "networkidle" } );
    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Report a link" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Tell the raven. Report a link" } ) ).toBeVisible();

    const field = page.getByRole( "textbox", { name: "Short link to report" } );
    const send = page.getByRole( "button", { name: "Send the report" } );

    await send.click();
    await expect( field ).toBeFocused();
    await expect( field ).toHaveAccessibleDescription( /Enter the short link/ );
    await field.fill( "https://www.example.org/some/page" );
    await send.click();
    await expect( page.getByLabel( "What is wrong with this link?" ) ).toBeFocused();
    await page.getByLabel( "What is wrong with this link?" ).fill( "The page copies the login form of my bank." );
    await page.getByLabel( "Your email address (optional)" ).fill( "jane" );
    await send.click();
    await expect( page.getByLabel( "Your email address (optional)" ) ).toBeFocused();
    await expect( page.getByLabel( "Your email address (optional)" ) )
        .toHaveAccessibleDescription( "Enter an email address, such as name@example.org." );
    await page.getByLabel( "Your email address (optional)" ).fill( "jane@example.org" );
    await send.click();
    await expect( page.getByText( "Agree to have your email address kept, or empty the field." ) ).toBeVisible();
    await page.getByLabel( "Your email address (optional)" ).fill( "" );
    await send.click();
    await expect( page.getByText( "This is not a short link of this site." ) ).toBeVisible();
    await expect( field ).toBeFocused();

    await field.fill( `${ baseURL ?? "" }/redirect/docs?api=http://api.other.test` );
    await send.click();
    await expect( page.getByText( "This is not a short link of this site." ) ).toBeVisible();

    await field.fill( `${ baseURL ?? "" }/redirect/docs?api=api.other.test` );
    await expect( page.getByText( "This link is hosted on api.other.test, whose administrator reads its reports." ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "Report it there" } ) ).toHaveAttribute( "href", /\/redirect\/docs\?api=api\.other\.test#report$/ );

    await field.fill( "unknown" );
    await send.click();
    await expect( page.getByText( "This short link does not exist." ) ).toBeVisible();

    await field.fill( `${ baseURL ?? "" }/redirect/docs` );
    await send.click();
    await expect( page.getByRole( "heading", { level: 1, name: "Thank you. Report sent" } ) ).toBeVisible();
    await expect( page.getByText( "Phishing, malware or illegal content?" ) ).toHaveCount( 0 );
    expect( reports ).toEqual( [ "unknown", "docs" ] );

    await page.getByRole( "button", { name: "Report another link" } ).click();
    await expect( field ).toBeFocused();
    await expect( field ).toHaveValue( "" );
} );

test( "Says in place of the lead of the report that the server does not answer", async ( { page } ) =>
{
    await page.route( api( "/v1/instance" ), ( route ) => route.abort() );
    await page.goto( "/report", { waitUntil: "networkidle" } );

    const notice = page.getByRole( "status" ).filter( { hasText: "The server does not answer" } );

    await expect( notice ).toContainText( "You can write your report in the meantime." );
    await expect( notice.getByRole( "button", { name: "Try again" } ) ).toBeVisible();
} );

test.describe( "In New York", () =>
{
    test.use( { timezoneId: "America/New_York" } );

    test( "Shows the dates of the API, sent in its own time zone, in the one of the visitor", async ( { page } ) =>
    {
        await page.route( api( "/v1/link/docs" ), ( route ) => route.fulfill( { json: linkBody( {
            createdAt: { date: "2026-12-07 02:30:00.000000", timezone: "Europe/Paris", timezone_type: 3 }
        } ) } ) );

        await page.goto( "/redirect/docs" );
        await expect( page.getByText( "6 Dec 2026, 20:30" ) ).toBeVisible();
    } );
} );
