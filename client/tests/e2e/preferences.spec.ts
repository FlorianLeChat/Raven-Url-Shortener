import { test, expect } from "./fixtures.js";

/**
 * Class the theme script of `app.html` puts on the root element in the dark theme.
 *
 * @author Claude
 */
const DARK_CLASS = /\bdark\b/;

test( "Switches the language in place, keeps the chosen theme and language after a reload, and still switches when the storage is blocked", async ( { page } ) =>
{
    await page.emulateMedia( { colorScheme: "light" } );
    await page.goto( "/shorten", { waitUntil: "networkidle" } );
    await page.getByLabel( "One or more addresses" ).fill( "https://www.example.org/guide" );
    await page.getByLabel( "One or more addresses" ).press( "Enter" );

    const html = page.locator( "html" );

    await expect( html ).not.toHaveClass( DARK_CLASS );
    await page.getByRole( "button", { name: "Switch to dark theme" } ).click();
    await expect( html ).toHaveClass( DARK_CLASS );

    const language = page.getByRole( "button", { name: "Language: English" } );
    const french = page.getByRole( "button", { name: "Français", exact: true } );

    await language.press( "Enter" );
    await french.press( "Escape" );
    await expect( french ).toBeHidden();
    await expect( language ).toBeFocused();
    await language.press( "Enter" );

    await expect( french ).toHaveAttribute( "lang", "fr" );
    await expect( page.getByRole( "button", { name: "English", exact: true } ) ).toHaveAttribute( "aria-current", "true" );
    await french.click();
    await expect( html ).toHaveAttribute( "lang", "fr" );
    await expect( page.getByRole( "heading", { level: 1, name: "Le corbeau vous écoute. Raccourcir des liens" } ) ).toBeVisible();
    await expect( page.getByLabel( "Adresse 1", { exact: true } ) ).toHaveValue( "https://www.example.org/guide" );
    await expect( page.getByRole( "button", { name: "Langue : Français" } ) ).toBeVisible();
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
