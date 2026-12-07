import { serveCaptcha } from "./mocks.js";
import { test, expect, type Page } from "@playwright/test";

const LINK_ID = "0193b6a0-0000-7000-8000-000000000000";
const TARGET = "https://www.example.org/guide";

/**
 * Builds a link as `GET /v1/link/{identifier}` answers it.
 *
 * @param overrides Fields that differ from an enabled, unreported and untrusted link to the target.
 * @author Claude
 */
const linkBody = ( overrides: Record<string, unknown> = {} ) => ( {
    id: LINK_ID,
    url: TARGET,
    slug: "docs",
    enabled: true,
    trusted: false,
    reported: false,
    createdAt: { date: "2026-12-06 10:00:00.000000", timezone: "UTC", timezone_type: 3 },
    updatedAt: null,
    options: {
        visits: 0,
        apiKey: null,
        expiresAt: null,
        maxVisits: null,
        passwordProtected: false,
        maxVisitsAction: "expire",
        webhook: null,
        mqtt: null
    },
    ...overrides
} );

/**
 * Answers the destination of the links with a blank page, so following a link never leaves the suite.
 *
 * @param page Page of the test.
 * @author Claude
 */
const serveTarget = ( page: Page ) =>
    page.route( "https://www.example.org/**", ( route ) => route.fulfill( { contentType: "text/html", body: "<title>Target</title>" } ) );

test( "Follows a bare short link through the warning, reports it, trusts it, then skips the warning by slug and by UUID", async ( { page } ) =>
{
    const reports: unknown[] = [];

    await serveTarget( page );
    await serveCaptcha( page );
    await page.route( "**/v1/link/*", ( route ) => route.fulfill( { json: linkBody() } ) );
    await page.route( `**/v1/link/${ LINK_ID }/report`, async ( route ) =>
    {
        const body = route.request().postDataJSON() as { email?: string };

        reports.push( body );

        if ( body.email !== undefined )
        {
            await route.fulfill( {
                status: 400,
                json: {
                    code: 400,
                    message: "The request is invalid.",
                    errors: { email: [ { code: "UNDELIVERABLE_ERROR", message: "The domain of this email address cannot receive mail." } ] }
                }
            } );

            return;
        }

        await route.fulfill( { status: 201, json: {} } );
    } );

    await page.goto( "/docs" );
    await expect( page ).toHaveURL( /\/redirect\/docs$/ );
    await expect( page ).toHaveTitle( "Before you go · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { name: "Hold on. Check where this link leads" } ) ).toBeVisible();

    const destination = page.getByRole( "region", { name: "This link leads to" } );

    await expect( destination.getByText( "www.example.org", { exact: true } ) ).toBeVisible();
    await expect( destination.getByText( TARGET ) ).toBeVisible();
    await expect( destination.getByText( "Updated" ) ).toHaveCount( 0 );
    await expect( destination.getByText( "6 Dec 2026, 10:00" ) ).toBeVisible();
    await expect( page.getByRole( "radio", { name: "Ask me again" } ) ).toBeChecked();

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
    expect( reports ).toEqual( [
        expect.objectContaining( { reason: "The page copies the login form of my bank.", email: "jane@example.invalid" } ),
        expect.not.objectContaining( { email: expect.anything() as unknown } )
    ] );

    await page.getByText( "Trust this link", { exact: true } ).click();
    await page.getByRole( "button", { name: "Continue to www.example.org" } ).click();
    await expect( page ).toHaveURL( TARGET );

    await page.goto( "/redirect/docs" );
    await expect( page ).toHaveURL( TARGET );

    await page.goto( `/redirect/${ LINK_ID }` );
    await expect( page ).toHaveURL( TARGET );
} );

test( "Asks the password of a protected link and shows the refusal of the API", async ( { page } ) =>
{
    await serveTarget( page );
    await page.route( "**/v1/link/secret", async ( route ) =>
    {
        const authorization = await route.request().headerValue( "Authorization" );

        if ( authorization === "Password right-password" )
        {
            await route.fulfill( { json: linkBody( { trusted: true } ) } );

            return;
        }

        const isWrong = authorization !== null;
        const message = isWrong ? "The password you provided for the shortcut link is invalid." : "A password is required.";

        await route.fulfill( { status: isWrong ? 403 : 401, json: { code: isWrong ? 403 : 401, message } } );
    } );

    await page.goto( "/redirect/secret" );
    await expect( page.getByRole( "heading", { name: "Locked. This link is protected by a password" } ) ).toBeVisible();

    const field = page.getByLabel( "Password", { exact: true } );
    const unlock = page.getByRole( "button", { name: "Unlock the link" } );

    await expect( unlock ).toBeDisabled();
    await field.fill( "wrong-password" );
    await unlock.click();
    await expect( page.getByText( "The password you provided for the shortcut link is invalid." ) ).toBeVisible();
    await expect( field ).toHaveAttribute( "aria-invalid", "true" );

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
    await page.route( "**/v1/link/*", async ( route ) =>
    {
        const identifier = new URL( route.request().url() ).pathname.split( "/" ).pop();

        switch ( identifier )
        {
            case "missing":
                await route.fulfill( { status: 404, json: { code: 404, message: "The requested resource was not found." } } );
                break;
            case "off":
                await route.fulfill( { json: linkBody( { enabled: false } ) } );
                break;
            case "flagged":
                await route.fulfill( { json: linkBody( { reported: true } ) } );
                break;
            case "old":
                await route.fulfill( { status: 410, json: { code: 410, message: "The specified shortcut link has expired." } } );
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
    await expect( page.getByRole( "main" ).getByText( "missing", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "Back to the home page" } ) ).toBeVisible();

    await page.goto( "/redirect/off" );
    await expect( page.getByRole( "heading", { name: "This link was disabled" } ) ).toBeVisible();

    await page.goto( "/redirect/flagged" );
    await expect( page.getByRole( "heading", { name: "This link is under review" } ) ).toBeVisible();

    await page.goto( "/redirect/old" );
    await expect( page.getByRole( "heading", { name: "This link is closed" } ) ).toBeVisible();
    await expect( page.getByText( "The specified shortcut link has expired." ) ).toBeVisible();

    await page.goto( "/redirect/script" );
    await expect( page.getByRole( "heading", { name: "This link cannot be opened" } ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "javascript" } ) ).toHaveCount( 0 );

    await page.goto( "/redirect/back-soon" );
    await expect( page.getByRole( "heading", { name: "The raven could not reach the server" } ) ).toBeVisible();

    isServerDown = false;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page ).toHaveURL( TARGET );
} );
