import { api, test, expect, fulfillError } from "./fixtures.js";

/**
 * Confirmation token of the mocked email: 32 bytes in hexadecimal.
 *
 * @author Claude
 */
const TOKEN = "0123456789abcdef".repeat( 4 );

/**
 * Token of a second email, whose link opens in the tab that already shows the page.
 *
 * @author Claude
 */
const NEXT_TOKEN = "fedcba9876543210".repeat( 4 );

test( "Confirms a reminder address with the token of its email, and says why the API refuses one", async ( { page } ) =>
{
    const tokens: string[] = [];

    await page.route( api( "/v1/reminder-email/confirm" ), async ( route ) =>
    {
        const { token } = route.request().postDataJSON() as { token: string };

        tokens.push( token );

        if ( tokens.length === 1 )
        {
            await fulfillError( route, 503, "The server is busy. Try again." );

            return;
        }

        if ( tokens.length === 2 )
        {
            await fulfillError( route, 404, "This confirmation link is invalid or has expired. Set the reminder email again to receive a new one." );

            return;
        }

        await route.fulfill( { status: 204 } );
    } );

    const confirm = page.getByRole( "button", { name: "Confirm the address" } );

    await page.goto( "/reminder", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "Confirm the reminders · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { level: 1, name: "Caw... This page needs the link from the email" } ) ).toBeVisible();
    await expect( page.getByText( "This address is incomplete. Open the link in the email again." ) ).toBeVisible();
    await expect( confirm ).toHaveCount( 0 );
    await expect( page.getByRole( "main" ).getByRole( "link", { name: "Manage a link" } ) ).toBeVisible();

    await page.goto( `/reminder#${ TOKEN }`, { waitUntil: "networkidle" } );
    await expect( page ).toHaveURL( /\/reminder$/ );
    await confirm.click();
    await expect( page.getByText( "The server is busy. Try again." ) ).toBeVisible();
    await expect( confirm ).toBeFocused();
    await confirm.click();
    await expect( page.getByText( "This confirmation link is invalid or has expired. Set the reminder email again to receive a new one." ) ).toBeVisible();

    await expect( confirm ).toHaveCount( 0 );

    await page.goto( "/" );
    await page.goto( `/reminder#${ TOKEN }`, { waitUntil: "networkidle" } );
    await page.evaluate( ( token ) => ( location.hash = token ), NEXT_TOKEN );
    await expect( page ).toHaveURL( /\/reminder$/ );
    await confirm.click();
    await expect( page.getByRole( "heading", { level: 1, name: "All set. The reminders are on" } ) ).toBeFocused();
    await expect( page.getByRole( "status" ) ).toHaveText( "You will get an email a week, then a day before the key expires." );
    await expect( page.getByRole( "main" ).getByRole( "link", { name: "Manage a link" } ) ).toBeVisible();
    expect( tokens ).toEqual( [ TOKEN, TOKEN, NEXT_TOKEN ] );
} );
