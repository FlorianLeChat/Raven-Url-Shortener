import { test, expect } from "@playwright/test";

test( "Opens the hidden terminal with its secret word, sleeps once, then teaches the raven its word", async ( { page } ) =>
{
    await page.emulateMedia( { reducedMotion: "reduce" } );
    await page.goto( "/", { waitUntil: "networkidle" } );

    await page.getByRole( "heading", { level: 1 } ).click();
    await page.keyboard.type( "hyperloop" );

    const terminal = page.getByRole( "dialog", { name: "Raven Industries" } );

    await expect( terminal ).toContainText( "This is Captain Howard, serial 10.60-D. End of mission." );
    await expect( terminal.getByText( "Iteration 01" ) ).toBeVisible();

    await terminal.getByRole( "button", { name: "Broadcast the Founder's warning on every frequency" } ).click();
    await expect( terminal ).toContainText( "No answer." );
    await terminal.getByRole( "button", { name: "Go to sleep" } ).click();
    await expect( terminal.getByText( "Iteration 02" ) ).toBeVisible();
    await expect( terminal ).toContainText( "You have seen this raven before." );

    await terminal.getByRole( "button", { name: "Watch the raven" } ).click();
    await terminal.getByRole( "button", { name: "Teach it a single word" } ).click();
    await terminal.getByRole( "button", { name: "Repeat the word until it croaks it back" } ).click();
    await expect( terminal ).toContainText( "END: THE RAVEN KEEPS WATCH." );
    await expect( terminal.getByRole( "link", { name: "Terminal Stories" } ) )
        .toHaveAttribute( "href", "https://pages.florian-dev.fr/floriantrayon/Terminal-Stories/" );

    await page.keyboard.press( "Escape" );
    await expect( terminal ).toBeHidden();
} );
