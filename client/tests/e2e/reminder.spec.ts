import { api, test, expect, fulfillError } from "./fixtures.js";

/**
 * Confirmation token of the mocked email: 32 bytes in hexadecimal.
 *
 * @author Claude
 */
const TOKEN = "0123456789abcdef".repeat( 4 );

test( "Confirms a reminder address with the token of its email, and says why the API refuses one", async ( { page } ) =>
{
    const tokens: string[] = [];

    await page.route( api( "/v1/reminder-email/confirm" ), async ( route ) =>
    {
        const { token } = route.request().postDataJSON() as { token: string };

        tokens.push( token );

        if ( tokens.length === 1 )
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
    await expect( page.getByText( "This page holds no confirmation token. Open the link in the email again." ) ).toBeVisible();
    await expect( confirm ).toHaveCount( 0 );
    await expect( page.getByRole( "main" ).getByRole( "link", { name: "Manage a link" } ) ).toBeVisible();

    await page.goto( `/reminder#${ TOKEN }`, { waitUntil: "networkidle" } );
    await page.reload( { waitUntil: "networkidle" } );
    await expect( page ).toHaveURL( /\/reminder$/ );
    await confirm.click();
    await expect( page.getByText( "This confirmation link is invalid or has expired. Set the reminder email again to receive a new one." ) ).toBeVisible();

    await expect( confirm ).toHaveCount( 0 );

    await page.goto( "/" );
    await page.goto( `/reminder#${ TOKEN }`, { waitUntil: "networkidle" } );
    await confirm.click();
    await expect( page.getByRole( "heading", { level: 1, name: "All set. The reminders are on" } ) ).toBeFocused();
    await expect( page.getByRole( "status" ) ).toHaveText( "Your address is confirmed. The reminders will come a week before the management key expires, then again the day before." );
    await expect( page.getByRole( "main" ).getByRole( "link", { name: "Manage a link" } ) ).toBeVisible();
    expect( tokens ).toEqual( [ TOKEN, TOKEN ] );
} );
