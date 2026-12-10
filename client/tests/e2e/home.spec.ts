import { serveCaptcha } from "./mocks.js";
import { test, expect, type Route } from "@playwright/test";

const API_KEY = "kY3n0QwV8pZ2rT5uX7aB9cD1eF4gH6jL0mN2oP8qR3s=";
const VERSION_PATTERN = /^Version \d/;
const EXPIRY_READING = /^That is [A-Z][a-z]+day,? \d{1,2} [A-Z][a-z]+ \d{4} at \d{2}:\d{2}\.$/;

/**
 * Answers a creation request like the API: the created link, with its API key shown once.
 *
 * @param route Intercepted `POST /v1/link` request.
 * @param slug Slug of the created link.
 * @author Claude
 */
const fulfillLink = ( route: Route, slug: string ) =>
{
    const body = route.request().postDataJSON() as { url: string; options: { maxVisits?: number } };

    return route.fulfill( {
        status: 201,
        json: {
            id: "0193b6a0-0000-7000-8000-000000000000",
            url: body.url,
            slug,
            enabled: true,
            trusted: false,
            reported: false,
            createdAt: { date: "2026-12-06 10:00:00.000000", timezone: "UTC", timezone_type: 3 },
            options: {
                visits: 0,
                apiKey: API_KEY,
                expiresAt: null,
                maxVisits: body.options.maxVisits ?? null,
                passwordProtected: false,
                maxVisitsAction: "expire",
                webhook: null,
                mqtt: null
            }
        }
    } );
};

test( "Reads a legal page, opens the shortener, accepts the legal documents, shortens addresses, retries a refused one, keeps the consent, then says when no link was created and the address led back to the shortener", async ( { page, isMobile } ) =>
{
    let attempts = 0;

    await page.route( "**/v1/link", async ( route ) =>
    {
        attempts++;

        if ( attempts > 3 )
        {
            await route.fulfill( {
                status: 418,
                json: {
                    code: 418,
                    message: "The specified URL leads to the URL shortener itself."
                }
            } );

            return;
        }

        if ( attempts === 2 )
        {
            await route.fulfill( {
                status: 400,
                json: {
                    code: 400,
                    message: "The request is invalid.",
                    errors: { url: [ { code: "unreachable", message: "The address does not answer (error 404)." } ] }
                }
            } );

            return;
        }

        await fulfillLink( route, attempts === 1 ? "docs" : "report" );
    } );

    const checkedSlugs: string[] = [];

    await serveCaptcha( page );
    await page.route( "**/v1/slug", async ( route ) =>
    {
        const { slug } = route.request().postDataJSON() as { slug: string };

        checkedSlugs.push( slug );
        await route.fulfill( { json: { available: slug !== "taken" } } );
    } );

    await page.goto( "/", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "Raven Url Shortener" );
    await expect( page.locator( "meta[property=\"og:title\"]" ) ).toHaveAttribute( "content", "Raven Url Shortener" );
    await expect( page.locator( "meta[name=\"description\"]" ) ).toHaveAttribute( "content", /^A self-hosted URL shortener/ );
    await expect( page.getByRole( "heading", { name: "Short links watched by a raven, without a single cookie" } ) ).toBeVisible();
    await expect( page.getByRole( "link", { name: "Skip to content" } ) ).toHaveAttribute( "href", "#content" );

    const footer = page.getByRole( "contentinfo" );

    await expect( footer.getByText( "All rights reserved." ) ).toBeVisible();
    await expect( footer.getByText( VERSION_PATTERN ) ).toBeVisible();

    const authorLink = footer.getByRole( "link", { name: "Florian Trayon" } );

    await expect( authorLink ).toHaveAttribute( "href", "https://www.florian-trayon.fr/" );
    await expect( authorLink ).toHaveAttribute( "target", "_blank" );
    await expect( authorLink ).toHaveAttribute( "rel", "external noopener noreferrer author" );

    if ( !isMobile )
    {
        await expect( page.getByRole( "link", { name: "API documentation" } ) ).toHaveAttribute( "target", "_blank" );
    }

    const privacyLink = footer.getByRole( "link", { name: "Privacy policy" } );

    expect( Math.round( ( await privacyLink.boundingBox() )?.height ?? 0 ) ).toBeGreaterThanOrEqual( 24 );
    await privacyLink.click();
    await expect( page.getByRole( "heading", { level: 1, name: "Privacy policy" } ) ).toBeVisible();
    await expect( page.getByText( "it may load Umami, an open-source audience measurement tool" ) ).toBeVisible();
    await footer.scrollIntoViewIfNeeded();
    await expect( page.getByRole( "banner" ) ).toBeInViewport();

    if ( isMobile )
    {
        await page.getByRole( "button", { name: "Open the menu" } ).click();
    }

    const navigation = page.getByRole( isMobile ? "dialog" : "navigation", { name: "Main navigation" } );

    await expect( navigation.getByText( "Manage a link" ) ).toBeVisible();
    await expect( navigation.getByText( "Soon" ) ).toBeVisible();
    await expect( navigation.getByRole( "link", { name: "Manage a link" } ) ).toHaveCount( 0 );
    await page.keyboard.press( "Escape" );
    await page.getByRole( "link", { name: "Raven Url Shortener" } ).click();

    await page.getByRole( "main" ).getByRole( "link", { name: "Shorten links" } ).click();
    await page.waitForURL( "**/shorten", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "Shorten links · Raven Url Shortener" );

    const paste = page.getByLabel( "Address to shorten" );

    await paste.fill( "example.org/docs" );
    await paste.press( "Enter" );
    await paste.fill( "https://example.org/report" );
    await paste.press( "Enter" );
    await expect( page.getByText( "2 addresses out of 10" ) ).toBeVisible();

    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await expect( page.getByText( "The address must start with http:// or https://" ) ).toBeVisible();
    await expect( page.getByText( "1 address to fix before you continue" ) ).toBeVisible();

    await page.getByLabel( "Address 1", { exact: true } ).fill( "https://example.org/docs" );

    const slug = page.getByLabel( "Short link for address 1" );

    await slug.fill( "taken" );
    await expect( page.getByText( "Another link already uses this short link." ) ).toBeVisible();
    await expect( slug ).toHaveAttribute( "aria-invalid", "true" );

    const docsChecked = page.waitForRequest( "**/v1/slug" );

    await slug.fill( "docs" );
    await expect( page.getByText( "Another link already uses this short link." ) ).toBeHidden();
    await docsChecked;
    await slug.fill( "taken" );
    await expect( page.getByText( "Another link already uses this short link." ) ).toBeVisible();
    await page.waitForTimeout( 600 );
    await slug.fill( "docs" );
    await page.getByRole( "button", { name: "Continue to options" } ).click();
    expect( checkedSlugs ).toEqual( [ "taken", "docs" ] );

    await expect( page.getByRole( "heading", { level: 1, name: "Link options" } ) ).toBeFocused();
    await expect( page.getByText( "A link stays online until it expires" ) ).toBeVisible();

    const password = page.getByRole( "checkbox", { name: "Password", exact: true } );
    const createButton = page.getByRole( "button", { name: "Create the 2 links" } );
    const consent = page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } );

    await expect( createButton ).toBeDisabled();
    await expect( page.getByText( "Accept the legal documents to create links." ) ).toBeVisible();
    await expect( page.getByRole( "list", { name: "Legal documents" } ).getByRole( "link" ) ).toHaveCount( 3 );
    await consent.check();
    await expect( createButton ).toBeEnabled();
    expect( await page.evaluate( () => localStorage.getItem( "raven:consent" ) ) ).not.toBeNull();

    const tips = page.getByRole( "note", { name: "The raven's advice" } );

    await expect( tips.getByRole( "listitem" ) ).toHaveCount( 3 );
    await expect( tips.getByText( "(applied)" ) ).toHaveCount( 0 );
    await expect( page.getByRole( "heading", { name: "Password Recommended" } ) ).toBeVisible();
    await expect( page.getByRole( "heading", { name: "Webhook Advanced" } ) ).toBeVisible();
    await expect( page.getByRole( "heading", { name: "MQTT broker Advanced" } ) ).toBeVisible();
    await expect( page.getByRole( "heading", { name: "API management", exact: true } ) ).toBeVisible();
    await expect( page.getByRole( "checkbox", { name: "Webhook" } ) ).toBeDisabled();
    await page.getByRole( "checkbox", { name: "API management" } ).press( "Space" );
    await expect( tips.getByText( "Turn on API management to change or delete the links later. (applied)" ) )
        .toBeVisible();

    await password.press( "Space" );
    await expect( tips.getByText( "Guard a private destination with a password. (applied)" ) ).toBeVisible();
    await expect( page.getByText( "Fill in or fix the options you turned on to continue." ) ).toBeVisible();
    await expect( createButton ).toBeDisabled();
    await password.press( "Space" );
    await expect( createButton ).toBeEnabled();

    const webhook = page.getByRole( "checkbox", { name: "Webhook" } );
    const webhookUrl = page.getByRole( "textbox", { name: "HTTPS address" } );

    await webhook.press( "Space" );
    await webhookUrl.fill( "http://hooks.example.org" );
    await expect( webhookUrl ).toHaveAttribute( "aria-invalid", "true" );
    await expect( page.getByText( "The address must start with https://" ) ).toBeVisible();
    await webhook.press( "Space" );
    await page.getByRole( "checkbox", { name: "Visit limit" } ).press( "Space" );
    await page.getByLabel( "Number of visits" ).fill( "100" );
    await expect( page.getByText( "100 visits, then expires" ) ).toBeVisible();

    const expiry = page.getByRole( "checkbox", { name: "Expiry date" } );

    await expiry.press( "Space" );
    await page.getByRole( "button", { name: "1 week" } ).click();
    await expect( page.getByText( EXPIRY_READING ) ).toBeVisible();
    await expiry.press( "Space" );

    const request = page.waitForRequest( "**/v1/link" );

    await createButton.click();
    expect( ( await request ).postDataJSON() ).toMatchObject( {
        url: "https://example.org/docs",
        slug: "docs",
        options: { maxVisits: 100, maxVisitsAction: "expire", apiManagement: true }
    } );

    await expect( page.getByRole( "heading", { level: 1, name: "Thank you! Your links are ready" } ) ).toBeFocused();
    await expect( page.getByText( "1 of 2 links created. Fix the others below and try again." ) ).toBeVisible();
    await expect( page.getByText( "API keys and webhook secrets are shown only once." ) ).toBeVisible();
    await expect( page.getByText( API_KEY ) ).toBeVisible();

    const targetBox = await page.getByRole( "link", { name: "https://example.org/docs" } ).boundingBox();

    expect( Math.round( targetBox?.height ?? 0 ) ).toBeGreaterThanOrEqual( 24 );

    await expect( page.getByText( "The address does not answer (error 404)." ) ).toBeVisible();

    await page.getByRole( "button", { name: "Try again" } ).click();
    await expect( page.getByText( "All 2 links are ready, and the raven is on watch." ) ).toBeVisible();
    await expect( page.getByText( "Failed" ) ).toBeHidden();

    await page.reload( { waitUntil: "networkidle" } );
    await paste.fill( "https://example.org/again" );
    await paste.press( "Enter" );
    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await expect( consent ).toBeChecked();
    await consent.uncheck();
    await expect( page.getByRole( "button", { name: "Create the link" } ) ).toBeDisabled();
    expect( await page.evaluate( () => localStorage.getItem( "raven:consent" ) ) ).toBeNull();

    await consent.check();
    await page.getByRole( "button", { name: "Create the link" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Caw... No link was created" } ) ).toBeFocused();
    await expect( page.getByText( "The raven could not create the link. Fix it below and try again." ) ).toBeVisible();
    await expect( page.getByText( "This does not affect the other links." ) ).toBeHidden();
    await expect( page.getByText( "The specified URL leads to the URL shortener itself." ) ).toBeVisible();
    await expect( page.getByText( "The raven won't fly in circles" ) ).toBeVisible();
    await expect( page.getByText( "418 I'm a teapot" ) ).toBeVisible();
    await expect( page.getByText( "Failed" ) ).toBeHidden();
} );

test( "Shows the error page on an unknown address, then leads back to the home page", async ( { page } ) =>
{
    await page.goto( "/nowhere/at-all", { waitUntil: "networkidle" } );
    await expect( page ).toHaveTitle( "This branch is empty · Raven Url Shortener" );
    await expect( page.getByRole( "heading", { level: 1, name: "Caw?! This branch is empty" } ) ).toBeVisible();
    await expect( page.getByText( "/nowhere/at-all", { exact: true } ) ).toBeVisible();

    await page.getByRole( "link", { name: "Back to the home page" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Short links watched by a raven, without a single cookie" } ) ).toBeVisible();
} );
