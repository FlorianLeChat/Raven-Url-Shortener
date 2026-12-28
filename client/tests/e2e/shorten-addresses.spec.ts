import type { Locator } from "@playwright/test";
import { api, test, expect, linkBody, serveCaptcha, instanceBody } from "./fixtures.js";

/**
 * Delay after which a custom slug typed by the reader is checked with the API, plus a margin.
 *
 * @author Claude
 */
const SLUG_CHECK_DELAY = 600;

/**
 * Pastes a text into a field as the clipboard of the browser would, with a `paste` event carrying the text.
 *
 * @param field Field receiving the paste.
 * @param text Pasted text.
 * @author Claude
 */
const pasteInto = ( field: Locator, text: string ) => field.evaluate( ( element, value ) =>
{
    const clipboardData = new DataTransfer();

    clipboardData.setData( "text/plain", value );
    element.dispatchEvent( new ClipboardEvent( "paste", { bubbles: true, cancelable: true, clipboardData } ) );
}, text );

test( "Collects the addresses typed, pasted and added in place, within the limit of ten, and undoes removing or clearing them", async ( { page } ) =>
{
    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    const paste = page.getByLabel( "One or more addresses" );
    const continueButton = page.getByRole( "button", { name: "Continue to options" } );
    const pastedLines = Array.from( { length: 10 }, ( _, index ) => `https://example.org/page-${ index }` ).join( "\n" );

    await expect( page.getByText( "The nest is empty." ) ).toBeVisible();
    await continueButton.click();
    await expect( page.getByText( "Enter an address.", { exact: true } ) ).toBeVisible();
    await expect( paste ).toBeFocused();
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

    await paste.fill( "not an address" );
    await paste.press( "Enter" );
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "not an address" );
    await expect( page.getByLabel( "Address 2", { exact: true } ) ).toHaveCount( 0 );
    await page.getByRole( "button", { name: "Clear all" } ).click();

    await pasteInto( paste, "See: example.org/a, then example.org/b.\nexample.org/a" );
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://example.org/a" );
    await expect( page.getByLabel( "Address 2", { exact: true } ) ).toHaveValue( "https://example.org/b" );
    await expect( page.getByLabel( "Address 3", { exact: true } ) ).toHaveValue( "https://example.org/a" );
    await expect( page.getByText( "Same address as row 1: you will get two short links." ) ).toHaveCount( 1 );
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
    await expect( page.getByText( "The list holds 10 addresses. 2 are still in the field above" ) ).toBeVisible();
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
    await expect( page.getByText( "The nest is empty." ) ).toBeVisible();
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
    const slug = page.getByLabel( "Ending for address 1" );
    const takenMessage = page.getByText( "This ending is taken. Pick another one, or empty the field for a random one." );

    await paste.fill( "https://www.example.org/guide" );
    await paste.press( "Enter" );
    const prefix = isMobile ? "/redirect/" : `${ new URL( baseURL ?? "" ).host }/redirect/`;

    await expect( page.getByText( prefix, { exact: true } ) ).toBeVisible();

    const address = page.getByLabel( "Address 1", { exact: true } );

    await address.fill( `${ baseURL ?? "" }/redirect/docs` );
    await slug.fill( "not a slug" );
    await expect( page.getByText( "This is already a short link of this site. Enter the address it leads to." ) ).toBeVisible();
    await expect( address ).toHaveAttribute( "aria-invalid", "true" );
    await expect( page.getByText( "Use letters, digits and hyphens only, 50 characters at most." ) ).toBeVisible();
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );
    await address.fill( "https://www.example.org/guide" );
    await expect( address ).toHaveAttribute( "aria-invalid", "false" );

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
    await expect( page ).toHaveTitle( /^Link options/ );
    await expect( page.getByText( "docs.example.org", { exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "list", { name: "Steps" } ).getByRole( "listitem" ).nth( 1 ) )
        .toHaveAttribute( "aria-current", "step" );

    await expect( page ).toHaveURL( /\/shorten$/ );

    const optionsHeading = page.getByRole( "heading", { level: 1, name: "Link options" } );

    await page.getByRole( "button", { name: "Back to addresses" } ).click();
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
    await expect( page.getByText( "4 wrong tries per visitor every 15 minutes." ) ).toBeVisible();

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

    const slug = page.getByLabel( "Ending for address 1" );

    await pasteInto( page.getByLabel( "One or more addresses" ), "example.org/a\nexample.org/b\nexample.org/c" );
    await expect( page.getByText( "2 addresses out of 2" ) ).toBeVisible();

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
    await expect( page.getByText( "Without an expiry date, a link stays online until someone deletes it." ) ).toBeVisible();
} );

test( "Keeps the addresses and the slugs in the tab when the page loads again, asks before the options are cleared, and starts a new list from the home page", async ( { page, isMobile } ) =>
{
    const analytics = {
        enabled: true,
        endpoint: "https://stats.raven.test/",
        projectId: "site",
        environment: "e2e",
        respectDnt: false
    };

    await page.route( "https://stats.raven.test/**", ( route ) => route.fulfill( { contentType: "text/javascript", body: "" } ) );
    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: { ...instanceBody(), analytics } } ) );
    await page.route( api( "/v1/slug" ), ( route ) => route.fulfill( { json: { available: true } } ) );
    await page.addInitScript( () =>
    {
        if ( location.hash === "#broken" )
        {
            sessionStorage.setItem( "raven:address-draft", "{ \"rows\": [ null, { \"url\": 1 } ], \"text\": 2 }" );
        }
    } );
    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    const paste = page.getByLabel( "One or more addresses" );
    const first = page.getByLabel( "Address 1", { exact: true } );

    await paste.fill( "https://example.org/one" );
    await paste.press( "Enter" );
    await page.getByLabel( "Ending for address 1" ).fill( "docs" );
    await paste.fill( "https://example.org/two" );
    await page.reload( { waitUntil: "networkidle" } );

    await expect( first ).toHaveValue( "https://example.org/one" );
    await expect( page.getByLabel( "Ending for address 1" ) ).toHaveValue( "docs" );
    await expect( paste ).toHaveValue( "https://example.org/two" );

    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await page.getByRole( "checkbox", { name: "Password", exact: true } ).press( "Space" );

    if ( isMobile )
    {
        await page.getByRole( "button", { name: "Menu" } ).click();
    }

    await page.getByRole( "banner" ).getByRole( "link", { name: "Manage a link" } ).click();

    const dialog = page.getByRole( "dialog" ).filter( { hasText: "Leave without saving?" } );

    await expect( dialog.getByText( "The addresses you typed stay in this tab, but the options you chose are cleared." ) ).toBeVisible();
    await dialog.getByRole( "button", { name: "Leave without saving" } ).click();
    await expect( page ).toHaveURL( /\/manage$/ );

    await page.goto( "/", { waitUntil: "networkidle" } );
    await page.getByLabel( "One or more addresses" ).fill( "https://example.org/three" );
    await page.getByLabel( "One or more addresses" ).press( "Enter" );
    await expect( first ).toHaveValue( "https://example.org/three" );
    await expect( page.getByLabel( "Ending for address 1" ) ).toHaveValue( "" );
    await expect( page.getByLabel( "Address 2", { exact: true } ) ).toHaveCount( 0 );

    await page.goBack();
    await expect( page.getByRole( "button", { name: "Shorten links" } ) ).toBeVisible();
    await page.getByLabel( "One or more addresses" ).fill( "https://example.org/four" );
    await page.getByLabel( "One or more addresses" ).press( "Enter" );
    await expect( first ).toHaveValue( "https://example.org/four" );
    await expect( page.getByLabel( "Address 2", { exact: true } ) ).toHaveCount( 0 );

    await page.goBack();
    await page.getByRole( "button", { name: "Shorten links" } ).click();
    await expect( first ).toHaveValue( "https://example.org/four" );

    await page.getByRole( "button", { name: "Clear all" } ).click();
    await expect.poll( () => page.evaluate( () => sessionStorage.getItem( "raven:address-draft" ) ) ).toBeNull();

    await page.goto( "/shorten#broken" );
    await page.reload( { waitUntil: "networkidle" } );
    await expect( first ).toHaveCount( 0 );
    await expect( paste ).toHaveValue( "" );
} );

test( "Creates the links without the options step, once the legal documents are accepted", async ( { page } ) =>
{
    const bodies: unknown[] = [];

    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        bodies.push( route.request().postDataJSON() );
        await route.fulfill( { status: 201, json: linkBody( { options: { apiKey: "kY3n0QwV8pZ2rT5uX7aB9cD1eF4gH6jL0mN2oP8qR3s=" } } ) } );
    } );
    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    const paste = page.getByLabel( "One or more addresses" );
    const createNow = page.getByRole( "button", { name: "Create now" } );
    const consent = page.getByRole( "checkbox", { name: "I have read and accept" } );

    await expect( createNow ).toHaveCount( 0 );
    await paste.fill( "not an address" );
    await createNow.click();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toBeFocused();
    await expect( consent ).toHaveCount( 0 );
    await page.getByLabel( "Address 1", { exact: true } ).fill( "https://www.example.org/guide" );

    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
    await page.goBack();
    await expect( paste ).toBeVisible();
    await expect( createNow ).toHaveCount( 0 );
    await page.goForward();
    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
    await page.goBack();

    await createNow.click();
    await expect( consent ).toBeFocused();
    await expect( page.getByText( "Accept the legal documents." ) ).toBeVisible();
    expect( bodies ).toHaveLength( 0 );

    const wayBack = page.getByRole( "link", { name: "Back to creating your links" } );

    await page.getByRole( "main" ).getByRole( "link", { name: "Privacy" } ).click();
    await expect( wayBack ).toBeVisible();
    await page.getByRole( "contentinfo" ).getByRole( "link", { name: "Terms", exact: true } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Terms of use" } ) ).toBeVisible();
    await wayBack.click();
    await expect( page.getByLabel( "Address 1", { exact: true } ) ).toHaveValue( "https://www.example.org/guide" );
    await consent.check();
    await createNow.click();

    await expect( page.getByRole( "heading", { level: 1, name: /Your link is ready/ } ) ).toBeFocused();
    await expect( page.getByText( "Your management key is shown only once." ) ).toBeVisible();
    expect( bodies ).toEqual( [ expect.objectContaining( { url: "https://www.example.org/guide", options: { apiManagement: true } } ) ] );
} );
