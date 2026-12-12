import { createHash } from "node:crypto";
import { API_URL } from "./environment.js";
import { test as base, expect, type Page, type Route } from "@playwright/test";

/**
 * Identifier of the link every mocked answer describes.
 *
 * @author Claude
 */
export const LINK_ID = "0193b6a0-0000-7000-8000-000000000000";

/**
 * Destination of the mocked links, answered by `serveTarget()`.
 *
 * @author Claude
 */
export const TARGET = "https://www.example.org/guide";

/**
 * Address of an endpoint of the mocked API, for `page.route()` and `page.waitForRequest()`.
 *
 * @param path Path of the endpoint, from `/v1`.
 * @author Claude
 */
export const api = ( path: string ): string => `${ API_URL }${ path }`;

/**
 * Builds a link as the API describes it: enabled, neither reported nor trusted, without any option.
 *
 * @param overrides Fields that differ, `options` merged into the default options.
 * @author Claude
 */
export const linkBody = ( overrides: Record<string, unknown> & { options?: Record<string, unknown> } = {} ) => ( {
    id: LINK_ID,
    url: TARGET,
    slug: "docs",
    enabled: true,
    trusted: false,
    reported: false,
    createdAt: { date: "2026-12-06 10:00:00.000000", timezone: "UTC", timezone_type: 3 },
    updatedAt: null,
    ...overrides,
    options: {
        visits: 0,
        apiKey: null,
        apiKeyExpiresAt: null,
        expiresAt: null,
        maxVisits: null,
        passwordProtected: false,
        maxVisitsAction: "expire",
        webhook: null,
        mqtt: null,
        reminder: null,
        ...overrides.options
    }
} );

/**
 * Answers a request with an error body of the API.
 *
 * @param route Intercepted request.
 * @param status HTTP status of the error.
 * @param message Translated message of the error.
 * @param violations Violations by field, for a `400` answer.
 * @author Claude
 */
export const fulfillError = ( route: Route, status: number, message: string, violations?: Record<string, string> ) =>
    route.fulfill( {
        status,
        json: {
            code: status,
            message,
            errors: violations && Object.fromEntries( Object.entries( violations )
                .map( ( [ field, violation ] ) => [ field, [ { code: "invalid", message: violation } ] ] ) )
        }
    } );

/**
 * Answers `GET /v1/captcha` with an ALTCHA challenge solved at its first number, so the browser solves it at once.
 * The suite builds the site with the check enabled: every spec that sends a form calls it first.
 *
 * @param page Page of the test.
 * @author Claude
 */
export const serveCaptcha = ( page: Page ) =>
    page.route( api( "/v1/captcha" ), ( route ) => route.fulfill( { json: {
        salt: "raven",
        algorithm: "SHA-256",
        challenge: createHash( "sha256" ).update( "raven0" ).digest( "hex" ),
        maxnumber: 10,
        signature: "test"
    } } ) );

/**
 * Answers the destination of the links with a blank page, so following a link never leaves the suite.
 *
 * @param page Page of the test.
 * @author Claude
 */
export const serveTarget = ( page: Page ) =>
    page.route( "https://www.example.org/**", ( route ) => route.fulfill( { contentType: "text/html", body: "<title>Target</title>" } ) );

/**
 * Opens the shortener, adds each address with the Enter key, then continues to the options.
 *
 * @param page Page of the test.
 * @param addresses Addresses to shorten.
 * @author Claude
 */
export const goToOptions = async ( page: Page, addresses: string[] ) =>
{
    const paste = page.getByLabel( "Address to shorten" );

    await page.goto( "/shorten", { waitUntil: "networkidle" } );

    for ( const address of addresses )
    {
        await paste.fill( address );
        await paste.press( "Enter" );
    }

    await page.getByRole( "button", { name: "Continue to options" } ).click();
    await expect( page.getByRole( "heading", { level: 1, name: "Link options" } ) ).toBeFocused();
};

/**
 * Test of the suite: any request to another host than the site that no `page.route()` answers is aborted, and fails
 * the test once it ends, so no spec ever reaches a real server and a missing mock names itself.
 *
 * @author Claude
 */
export const test = base.extend<{ isolateNetwork: undefined }>( {
    isolateNetwork: [ async ( { context, baseURL }, use ) =>
    {
        const site = new URL( baseURL ?? "" ).origin;
        const escaped: string[] = [];

        await context.route( ( url ) => url.origin !== site, async ( route ) =>
        {
            escaped.push( `${ route.request().method() } ${ route.request().url() }` );
            await route.abort( "blockedbyclient" );
        } );

        await use( undefined );

        expect( escaped, "Requests no mock answered" ).toEqual( [] );
    }, { auto: true } ]
} );

export { expect };
