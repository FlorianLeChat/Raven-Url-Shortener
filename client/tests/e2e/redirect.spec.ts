import type { Route } from "@playwright/test";
import { api, test, expect, TARGET, LINK_ID, linkBody, serveTarget, fulfillError, serveCaptcha } from "./fixtures.js";

/**
 * Identifier the API gives the link of a request, taken from the last segment of its address.
 *
 * @param route Intercepted `GET /v1/link/{identifier}` request.
 * @author Claude
 */
const identifierOf = ( route: Route ): string => new URL( route.request().url() ).pathname.split( "/" ).pop() ?? "";

test( "Follows a bare short link through the warning, reports it, then remembers the trust given to one link or to all", async ( { page, baseURL } ) =>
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
    await expect( page.getByRole( "radio", { name: "Ask me again" } ) ).toBeChecked();
    await expect( page.getByRole( "button", { name: "Continue to www.example.org" } ) ).toBeInViewport( { ratio: 1 } );

    const reportToggle = page.getByRole( "button", { name: "Report this link" } );

    await reportToggle.click();
    await expect( reportToggle ).toHaveAttribute( "aria-expanded", "true" );

    const reason = page.getByLabel( "What is wrong with this link?" );
    const send = page.getByRole( "button", { name: "Send the report" } );

    await expect( reason ).toBeFocused();
    await expect( page.getByRole( "heading", { level: 2, name: "Report this link" } ) ).toBeInViewport();
    await reason.fill( "Phishing" );
    await expect( send ).toBeDisabled();
    await reason.fill( "The page copies the login form of my bank." );
    await page.getByLabel( "Your email address (optional)" ).fill( "jane@example.invalid" );
    await expect( send ).toBeDisabled();
    await page.getByText( "I agree that my email address is kept" ).click();
    await send.click();
    await expect( page.getByText( "The domain of this email address cannot receive mail." ) ).toBeVisible();

    await page.getByLabel( "Your email address (optional)" ).fill( "" );
    await send.click();
    await expect( page.getByRole( "status" ).filter( { hasText: "Report sent." } ) ).toBeVisible();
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
    await page.getByText( "Trust this link", { exact: true } ).click();
    await page.getByRole( "button", { name: "Continue to www.example.org" } ).click();
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/docs" );
    await expect( page ).toHaveURL( TARGET );
    await page.goto( `/redirect/${ LINK_ID }` );
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/1" );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();
    await page.getByText( "Trust every link", { exact: true } ).click();
    await page.getByRole( "button", { name: "Continue to www.example.org" } ).click();
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/2" );
    await expect( page ).toHaveURL( TARGET );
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
    await expect( page.getByRole( "heading", { name: "Locked. This link is protected by a password" } ) ).toBeVisible();
    await expect( page ).toHaveTitle( "This link is protected by a password · Raven Url Shortener" );

    const field = page.getByLabel( "Password", { exact: true } );
    const unlock = page.getByRole( "button", { name: "Unlock the link" } );

    await expect( unlock ).toBeDisabled();
    await field.fill( "wrong-password" );
    await unlock.click();
    await expect( page.getByText( "The password you provided for the shortcut link is invalid." ) ).toBeVisible();
    await expect( field ).toHaveAttribute( "aria-invalid", "true" );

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

    isServerDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page ).toHaveURL( TARGET );
} );
