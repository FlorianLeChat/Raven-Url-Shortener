import type { Locator } from "@playwright/test";
import { api, test, expect, instanceBody } from "./fixtures.js";

/**
 * Delay after which a custom slug typed by the reader is checked with the API, plus a margin.
 *
 * @author Claude
 */
const SLUG_CHECK_DELAY = 600;

/**
 * Pastes a text into a field as the clipboard of the browser would, with a `paste` event carrying the text. The event
 * is a plain `Event` given a `clipboardData`: Firefox drops the data passed to the constructor of a `ClipboardEvent`.
 *
 * @param field Field receiving the paste.
 * @param text Pasted text.
 * @author Claude
 */
const pasteInto = ( field: Locator, text: string ) => field.evaluate( ( element, value ) =>
{
    const data = new DataTransfer();
    const event = new Event( "paste", { bubbles: true, cancelable: true } );

    data.setData( "text/plain", value );
    Object.defineProperty( event, "clipboardData", { value: data } );
    element.dispatchEvent( event );
}, text );

test( "Collects the addresses typed, pasted and added in place, within the limit of ten, and undoes removing or clearing them", async ( { page } ) =>
{
    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    const paste = page.getByLabel( "One or more addresses" );
    const continueButton = page.getByRole( "button", { name: "Continue to options" } );
    const pastedLines = Array.from( { length: 10 }, ( _, index ) => `https://example.org/page-${ index }` ).join( "\n" );

    await expect( page.getByText( "The nest is empty. Enter an address above to start." ) ).toBeVisible();
    await expect( continueButton ).toBeDisabled();
    await expect( page.getByRole( "button", { name: "Add an empty row" } ) ).toHaveCount( 0 );

    await pasteInto( paste, "example.org/pasted" );
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://example.org/pasted" );
    await expect( page.getByRole( "status" ).filter( { hasText: "1 address out of 10" } ) ).toBeVisible();
    await page.getByRole( "button", { name: "Remove address 1" } ).click();
    await expect( paste ).toBeFocused();
    await expect( page.getByRole( "status" ).filter( { hasText: "Address removed." } ) ).toBeVisible();
    await page.getByRole( "button", { name: "Undo" } ).click();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://example.org/pasted" );
    await page.getByRole( "button", { name: "Clear all" } ).click();

    await paste.fill( "example" );
    await continueButton.click();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toBeFocused();
    await expect( paste ).toHaveValue( "" );
    await page.getByRole( "button", { name: "Clear all" } ).click();

    await paste.fill( "example" );
    await paste.press( "Enter" );
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "example" );
    await expect( page.getByText( "The address needs a domain, such as example.org." ) ).toBeVisible();
    await expect( page.getByText( "1 address to fix before you continue" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Add an empty row" } ).click();
    await expect( page.getByText( "Enter an address." ) ).toBeHidden();

    await pasteInto( paste, pastedLines );
    await expect( page.getByText( "10 addresses out of 10" ) ).toBeVisible();
    await expect( page.getByText( "The list holds 10 addresses at most: 2 wait in the field above." ) ).toBeVisible();
    await expect( paste ).toHaveValue( "https://example.org/page-8 https://example.org/page-9" );
    await expect( page.getByLabel( "Address 3", { exact: true } ) ).toHaveValue( "https://example.org/page-0" );
    await expect( page.getByRole( "button", { name: "Add an empty row" } ) ).toBeDisabled();

    await continueButton.click();
    await expect( page.getByText( "Enter an address." ) ).toBeVisible();
    await expect( page.getByText( "2 addresses to fix before you continue" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Remove address 2" } ).click();
    await page.getByLabel( "Address 1", { exact: true } ).fill( "example.org/typed" );
    await page.getByLabel( "Address 1", { exact: true } ).blur();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://example.org/typed" );
    await expect( page.getByText( "9 addresses out of 10" ) ).toBeVisible();
    await expect( page.getByText( "to fix before you continue" ) ).toBeHidden();
    await paste.press( "Enter" );
    await expect( page.getByText( "10 addresses out of 10" ) ).toBeVisible();
    await expect( paste ).toHaveValue( "https://example.org/page-9" );
    await paste.fill( "" );

    await page.getByRole( "button", { name: "Clear all" } ).click();
    await expect( page.getByText( "The nest is empty. Enter an address above to start." ) ).toBeVisible();
    await expect( continueButton ).toBeDisabled();
    await expect( page.getByRole( "status" ).filter( { hasText: "Addresses cleared." } ) ).toBeVisible();
    await page.getByRole( "button", { name: "Undo" } ).click();
    await expect( page.getByText( "10 addresses out of 10" ) ).toBeVisible();
    await page.getByRole( "button", { name: "Clear all" } ).click();
    await paste.fill( "https://example.org/next" );
    await paste.press( "Enter" );
    await expect( page.getByRole( "button", { name: "Undo" } ) ).toBeHidden();
} );

test( "Checks a custom slug once the reader stops typing, asks once per slug, and keeps the rows between the steps and through the history", async ( { page, baseURL, isMobile } ) =>
{
    const checkedSlugs: string[] = [];

    await page.clock.install();
    await page.route( api( "/v1/slug" ), async ( route ) =>
    {
        const { slug } = route.request().postDataJSON() as { slug: string };

        checkedSlugs.push( slug );
        await route.fulfill( { json: { available: slug !== "taken" } } );
    } );

    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    const paste = page.getByLabel( "One or more addresses" );
    const slug = page.getByLabel( "Slug for address 1" );
    const takenMessage = page.getByText( "This slug is in use, or was used by a former link." );

    await paste.fill( "https://www.example.org/guide" );
    await paste.press( "Enter" );
    const prefix = isMobile ? "/redirect/" : `${ new URL( baseURL ?? "" ).host }/redirect/`;

    await expect( page.getByText( prefix, { exact: true } ) ).toBeVisible();

    await slug.fill( "not a slug" );
    await expect( page.getByText( "Use letters, digits and hyphens only, 50 characters at most." ) ).toBeVisible();
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );

    await slug.fill( "tak" );
    await slug.fill( "taken" );
    await page.clock.runFor( SLUG_CHECK_DELAY );
    await expect( takenMessage ).toBeVisible();
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );

    await slug.fill( "docs" );
    await expect( takenMessage ).toBeHidden();
    await page.clock.runFor( SLUG_CHECK_DELAY );
    await expect.poll( () => checkedSlugs ).toEqual( [ "taken", "docs" ] );

    await slug.fill( "taken" );
    await page.clock.runFor( SLUG_CHECK_DELAY );
    await expect( takenMessage ).toBeVisible();
    await slug.fill( "docs" );
    await page.clock.runFor( SLUG_CHECK_DELAY );

    await paste.fill( "docs.example.org" );
    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Link options" } ) ).toBeFocused();
    await expect( page.getByText( "docs.example.org", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "list", { name: "Steps" } ).getByRole( "listitem" ).nth( 1 ) )
        .toHaveAttribute( "aria-current", "step" );

    await expect( page ).toHaveURL( /\/shorten$/ );

    const optionsHeading = page.getByRole( "heading", { level: 1, name: "Link options" } );

    await page.getByRole( "button", { name: "Edit addresses" } ).click();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://www.example.org/guide" );
    await expect( slug ).toHaveValue( "docs" );
    await expect( page ).toHaveURL( /\/shorten$/ );
    await page.goForward();
    await expect( optionsHeading ).toBeVisible();
    await page.goBack();
    await expect( slug ).toHaveValue( "docs" );
    expect( checkedSlugs ).toEqual( [ "taken", "docs" ] );
} );

test( "Follows the longest life and the password limit of the instance", async ( { page } ) =>
{
    const instance = instanceBody();
    const limits = { ...instance.limits, expirationDays: 60, passwordFailures: 4 };

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instance, limits } } ) );
    await page.goto( "/shorten", { waitUntil: "networkidle" } );
    await pasteInto( page.getByLabel( "One or more addresses" ), "example.org/a" );
    await page.getByRole( "button", { name: "Continue to options" } ).click();

    await page.getByRole( "checkbox", { name: "Password", exact: true } ).press( "Space" );
    await expect( page.getByText( "Wrong tries allowed for each visitor every 15 minutes: 4." ) ).toBeVisible();

    await page.getByRole( "checkbox", { name: "Expiry date" } ).press( "Space" );
    await expect( page.getByRole( "button", { name: "1 month" } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "6 months" } ) ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "1 year" } ) ).toHaveCount( 0 );

    const latest = new Intl.DateTimeFormat( "en-GB", { dateStyle: "long" } ).format( Date.now() + ( 60 * 86_400_000 ) );
    const field = page.getByLabel( "Expires on" );
    const dayIn = ( days: number ) => `${ new Date( Date.now() + ( days * 86_400_000 ) ).toISOString().slice( 0, 10 ) }T12:00`;

    await expect( page.getByText( `Pick a date from tomorrow to ${ latest }.` ) ).toBeVisible();
    await field.fill( dayIn( 62 ) );
    await expect( field ).toHaveAttribute( "aria-invalid", "true" );
    await field.fill( dayIn( 30 ) );
    await expect( field ).not.toHaveAttribute( "aria-invalid", "true" );
} );

test( "Follows the batch and the slug lengths of the instance, and leaves out a closed expiration", async ( { page } ) =>
{
    const instance = instanceBody( { expiration: false } );
    const limits = { ...instance.limits, batchSize: 2, slugMinLength: 4, slugMaxLength: 8, keyValidityMonths: 1, unvisitedDays: 0 };

    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instance, limits } } ) );
    await page.route( api( "/v1/slug" ), ( route ) => route.fulfill( { json: { available: true } } ) );
    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    const slug = page.getByLabel( "Slug for address 1" );

    await pasteInto( page.getByLabel( "One or more addresses" ), "example.org/a\nexample.org/b\nexample.org/c" );
    await expect( page.getByText( "2 addresses out of 2" ) ).toBeVisible();
    await expect( page.getByText( "Slug: letters, digits and hyphens, 4 to 8 characters" ) ).toBeVisible();

    for ( const refused of [ "abc", "nine-char" ] )
    {
        await slug.fill( refused );
        await expect( page.getByText( "Use letters, digits and hyphens only, 4 to 8 characters." ) ).toBeVisible();
    }

    await slug.fill( "four" );
    await expect( page.getByText( "Use letters, digits and hyphens only, 4 to 8 characters." ) ).toHaveCount( 0 );
    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await expect( page.getByRole( "checkbox", { name: "Password" } ) ).toBeVisible();
    await expect( page.getByRole( "checkbox", { name: "Expiry date" } ) ).toHaveCount( 0 );
    await expect( page.getByText( "A link without an expiry date stays online until someone deletes it." ) ).toBeVisible();
} );
