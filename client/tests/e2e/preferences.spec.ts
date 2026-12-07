import { test, expect } from "@playwright/test";

/**
 * Class the theme script of `app.html` puts on the root element in the dark theme.
 *
 * @author Claude
 */
const DARK_CLASS = /\bdark\b/;

test( "Keeps the chosen theme and language after a reload, and still switches when the storage is blocked", async ( { page } ) =>
{
    await page.emulateMedia( { colorScheme: "light" } );
    await page.goto( "/", { waitUntil: "networkidle" } );

    const html = page.locator( "html" );

    await expect( html ).not.toHaveClass( DARK_CLASS );
    await page.getByRole( "button", { name: "Switch to dark theme" } ).click();
    await expect( html ).toHaveClass( DARK_CLASS );

    await page.getByRole( "button", { name: "FR Switch to French" } ).click();
    await expect( html ).toHaveAttribute( "lang", "fr" );
    await expect( page.getByRole( "button", { name: "EN Passer en anglais" } ) ).toBeVisible();
    await expect( html ).toHaveClass( DARK_CLASS );

    const stored = await page.evaluate( () => [ localStorage.getItem( "raven:theme" ), localStorage.getItem( "raven:locale" ) ] );

    expect( stored ).toEqual( [ "dark", "fr" ] );

    await page.addInitScript( () =>
    {
        Object.defineProperty( window, "localStorage", { get: () =>
        {
            throw new DOMException( "Blocked", "SecurityError" );
        } } );
    } );

    await page.emulateMedia( { colorScheme: "dark" } );
    await page.reload( { waitUntil: "networkidle" } );
    await expect( html ).toHaveClass( DARK_CLASS );
    await page.getByRole( "button", { name: "Switch to light theme" } ).click();
    await expect( html ).not.toHaveClass( DARK_CLASS );
} );
