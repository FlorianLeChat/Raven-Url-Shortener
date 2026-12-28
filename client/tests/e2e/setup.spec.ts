import { api, test, expect, fulfillError, instanceBody, openSettings } from "./fixtures.js";

/**
 * Administrator key the mocked setup issues.
 *
 * @author Claude
 */
const ISSUED_KEY = "issued-admin-key-000000000000000000000000000=";

test( "Sends a fresh instance to its setup, which refuses a wrong token at once and a wrong setting, then issues the key and opens the management page", async ( { page } ) =>
{
    const tokens: string[] = [];
    const bodies: unknown[] = [];

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instanceBody(), initialized: false } } ) );
    await page.route( api( "/v1/instance/setup-token" ), async ( route ) =>
    {
        const { token } = route.request().postDataJSON() as { token: string };

        tokens.push( token );

        if ( token !== "good-token" )
        {
            await fulfillError( route, 403, "The setup token is wrong or expired." );

            return;
        }

        await route.fulfill( { status: 204 } );
    } );
    await page.route( api( "/v1/instance/setup" ), async ( route ) =>
    {
        const body = route.request().postDataJSON() as { token: string; smtp: { username: string } };

        bodies.push( body );

        if ( body.smtp.username === "" )
        {
            await fulfillError( route, 400, "The request is invalid.", { "smtp.username": "Enter the username." } );

            return;
        }

        await route.fulfill( {
            status: 201,
            json: { ...instanceBody( { webhooks: false } ), apiKey: ISSUED_KEY, caller: undefined }
        } );
    } );

    await page.goto( "/shorten" );
    await expect( page ).toHaveURL( /\/setup$/ );
    await expect( page.getByRole( "heading", { level: 1, name: "A raven moves in. Set up the instance" } ) ).toBeVisible();
    await expect( page.getByText( "php bin/console app:setup-token" ).first() ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Copy the Docker command" } ) ).toBeVisible();

    const continueButton = page.getByRole( "button", { name: "Continue" } );

    await continueButton.click();
    await expect( page.getByText( "Paste the setup token to continue." ) ).toBeVisible();
    await expect( page.getByRole( "textbox", { name: "Setup token" } ) ).toBeFocused();
    await page.getByRole( "textbox", { name: "Setup token" } ).fill( "wrong-token" );
    await continueButton.click();

    const token = page.getByRole( "textbox", { name: "Setup token" } );

    await expect( page.getByText( "The setup token is wrong or expired." ) ).toBeVisible();
    await expect( token ).toHaveAttribute( "aria-invalid", "true" );
    await expect( token ).toBeFocused();
    await token.fill( "good-token" );
    await continueButton.click();

    const webhooks = page.getByRole( "checkbox", { name: "Webhooks" } );

    await expect( webhooks ).toBeChecked();
    await webhooks.press( "Space" );
    await continueButton.click();

    await page.getByRole( "banner" ).getByRole( "link" ).first().click();
    await expect( page.getByRole( "dialog", { name: "Leave without saving?" } ) ).toBeVisible();
    await page.getByRole( "button", { name: "Stay on this page" } ).click();
    await expect( page.getByRole( "dialog", { name: "Leave without saving?" } ) ).toBeHidden();

    const website = page.getByRole( "textbox", { name: "Address of the website" } );

    await expect( website ).toHaveValue( new URL( page.url() ).origin );
    await expect( page.getByRole( "textbox", { name: "SMTP host" } ) ).toBeHidden();
    await openSettings( page, "Mail and notifications" );
    await page.getByRole( "checkbox", { name: "Mail server" } ).press( "Space" );
    await page.getByRole( "textbox", { name: "SMTP host" } ).fill( "smtp.example.com" );
    await page.getByRole( "button", { name: "Back" } ).click();
    await expect( webhooks ).not.toBeChecked();
    await continueButton.click();
    await expect( website ).toBeVisible();
    await page.getByRole( "button", { name: "Set up the instance" } ).click();

    const account = page.getByRole( "textbox", { name: "Username" } );

    await expect( account ).toHaveAttribute( "aria-invalid", "true" );
    await expect( account ).toBeFocused();
    await expect( page.getByText( "Enter the username." ) ).toBeVisible();
    await expect( page.getByText( "Fix the fields in red, then try again." ) ).toBeVisible();
    await account.fill( "raven@example.com" );
    await page.getByRole( "button", { name: "Set up the instance" } ).click();

    await expect( page.getByText( ISSUED_KEY ) ).toBeVisible();

    const finish = page.getByRole( "button", { name: "Open the management page" } );

    await expect( finish ).toBeDisabled();
    await page.getByRole( "banner" ).getByRole( "link" ).first().click();
    await expect( page.getByText( "Save the key before you go on." ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/setup$/ );

    await page.getByRole( "button", { name: "I saved it" } ).click();
    await finish.click();
    await expect( page ).toHaveURL( /\/manage$/ );
    expect( tokens ).toEqual( [ "wrong-token", "good-token" ] );
    expect( bodies ).toMatchObject( [
        { token: "good-token", linkCreation: true, webhooks: false, mqtt: true, smtp: { host: "smtp.example.com", username: "" } },
        { token: "good-token", smtp: { username: "raven@example.com", password: null }, captcha: { enabled: true }, rateLimits: { enabled: true } }
    ] );
} );

test( "Holds the setup page while the API cannot be reached, then says an instance already set up needs nothing", async ( { page } ) =>
{
    let isReachable = false;

    await page.route( api( "/v1/instance" ), async ( route ) =>
    {
        if ( isReachable )
        {
            await route.fulfill( { json: instanceBody() } );

            return;
        }

        await route.abort( "connectionrefused" );
    } );

    await page.goto( "/setup" );
    await expect( page.getByRole( "heading", { level: 1, name: "Caw... The raven could not reach the API" } ) ).toBeVisible();
    await expect( page.getByText( "Check that the API is running" ) ).toBeVisible();
    await expect( page.getByRole( "textbox", { name: "Setup token" } ) ).toHaveCount( 0 );

    isReachable = true;
    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "The raven is already here. This instance is already set up" } ) ).toBeVisible();
    await expect( page.getByText( "php bin/console app:access-key create Alice --capability=admin" ) ).toBeVisible();
    await expect( page ).toHaveURL( /\/setup$/ );
    await expect( page.getByRole( "textbox", { name: "Setup token" } ) ).toHaveCount( 0 );
} );
