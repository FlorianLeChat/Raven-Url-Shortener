import { createChallenge } from "altcha-lib";
import { API_URL } from "./environment.js";
import { deriveKey } from "altcha-lib/algorithms/pbkdf2";
import { test as base, expect, type Page, type Route, type Locator } from "@playwright/test";

/**
 * Identifier of the link every mocked answer describes.
 *
 * @author Claude
 */
export const LINK_ID = "0193b6a0-0000-7000-8000-000000000000";

/**
 * Stars an empty field shows for a saved secret, which the API never sends back.
 *
 * @author Claude
 */
export const SAVED_SECRET = "************";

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
 * Builds a page of a list as the API answers it, twenty items at a time.
 *
 * @param items Every item of the list.
 * @param page Page to answer, from 1.
 * @author Claude
 */
export const pageBody = ( items: unknown[], page = 1 ) => ( {
    items: items.slice( ( page - 1 ) * 20, page * 20 ),
    total: items.length,
    page,
    pageSize: 20
} );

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
    trustedBy: null,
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
 * Message of the API for an address Google Safe Browsing suspects.
 *
 * @author Claude
 */
export const UNSAFE_URL_MESSAGE = "This URL may be dangerous: Google Safe Browsing suspects it of phishing.";

/**
 * Answers a request as the API refuses an address Google Safe Browsing suspects.
 *
 * @param route Intercepted request.
 * @author Claude
 */
export const refuseUnsafeUrl = ( route: Route ) => route.fulfill( {
    status: 400,
    json: {
        code: 400,
        message: "The request is invalid.",
        errors: { url: [ { code: "UNSAFE_URL_ERROR", message: UNSAFE_URL_MESSAGE } ] }
    }
} );

/**
 * Answers a request to `GET /v2/captcha` with an ALTCHA challenge solved at its first counter, so the browser solves it
 * at once.
 *
 * @param route Request to answer.
 * @author Claude
 */
export const fulfillCaptcha = async ( route: Route ) =>
    route.fulfill( { json: await createChallenge( {
        cost: 1,
        counter: 0,
        algorithm: "PBKDF2/SHA-256",
        deriveKey,
        hmacSignatureSecret: "test"
    } ) } );

/**
 * Answers the CAPTCHA challenges of the server of the site (see `fulfillCaptcha()`).
 * The suite builds the site with the check enabled: every spec that sends a form calls it first.
 *
 * @param page Page of the test.
 * @author Claude
 */
export const serveCaptcha = ( page: Page ) => page.route( api( "/v2/captcha" ), fulfillCaptcha );

/**
 * Settings of an instance at the defaults of the server, as the administrator reads them.
 *
 * @author Claude
 */
const ADMIN_SETTINGS = {
    frontendUrl: "https://url.raven.test",
    expirationDays: 365,
    mqttTlsPortsOnly: true,
    maxLinksPerKey: 100,
    randomSlugLength: 8,
    reservedSlugs: [ "login", "paypal" ],
    trustedDomains: [ "wikipedia.org" ],
    linkQuotas: {
        perClient: 30,
        perBlock: 100,
        perSite: 20,
        perClientSite: 10,
        checksPerClient: 60,
        checksPerBlock: 300,
        batchSize: 10
    },
    targetCheck: { enabled: true, acceptedStatuses: [ "200-299" ], maxRedirects: 1 },
    customSlugs: { minLength: 1, maxLength: 50, reuse: false },
    managementKeys: { validityMonths: 3, graceDays: 30 },
    reports: {
        clientDays: 30,
        perClientDaily: 10,
        lockingReports: 3,
        trustedMax: 10,
        lockOnThreat: true,
        freezeLinks: true,
        emailDays: 30,
        retentionDays: 365
    },
    statistics: { retentionDays: 365, referrerHosts: 100 },
    unvisitedLinks: { enabled: true, days: 365 },
    privateApi: { enabled: false, allowedOrigins: [], hasKey: false },
    safeBrowsing: { enabled: false, hasApiKey: false, blockWhenUnavailable: true, checksPerClient: 200 },
    rateLimits: {
        enabled: false,
        readApi: 120,
        writeApi: 30,
        webhook: 60,
        passwordChecks: 20,
        passwordFailures: 10,
        linkPasswordFailures: 100
    },
    trustRequests: { delayDays: 30, retentionDays: 365 },
    mcp: {
        enabled: true,
        tools: [
            "create_link",
            "check_slug",
            "report_link",
            "get_link",
            "list_links",
            "get_link_statistics",
            "update_link",
            "set_link_state",
            "rotate_key",
            "delete_link",
            "create_links",
            "inspect_link",
            "get_qr_code",
            "get_management_key",
            "compare_statistics",
            "attach_link",
            "detach_link",
            "regenerate_slug",
            "regenerate_id",
            "request_trust",
            "test_webhook",
            "test_mqtt"
        ],
        readOnly: false,
        captchaFree: false,
        dailyLinks: 3
    },
    smtp: { enabled: false, host: "", port: 587, tls: "explicit", username: "", hasPassword: false },
    operatorWebhook: { enabled: false, url: "", format: "generic", events: [], hasSecret: false },
    operatorMqtt: {
        enabled: false,
        host: "",
        port: 1883,
        username: "",
        hasPassword: false,
        tls: false,
        tlsCaFile: "",
        topicPrefix: "raven",
        qos: 1,
        retain: false,
        events: []
    }
};

/**
 * Body of `GET /v1/instance` and `PATCH /v1/instance`: every feature open and an anonymous caller, unless the test
 * says otherwise. The anti-robot check is on, as in production, so its request is exercised, and the analytics are
 * off, so their script is never loaded. The facts of the legal documents are filled in, and
 * nothing is declared about the personal data. An administrator also reads the
 * settings of the instance, at their defaults.
 *
 * @param features Features that differ from an open instance.
 * @param caller Rights of the credential the request sent.
 * @author Claude
 */
export const instanceBody = (
    features: Partial<Record<"linkCreation" | "webhooks" | "mqtt" | "mcp" | "expiration", boolean>> = {},
    caller: { admin?: boolean; capabilities?: string[] } = {}
) => ( {
    initialized: true,
    version: "1.2.3",
    features: { linkCreation: true, webhooks: true, mqtt: true, mcp: true, expiration: true, ...features },
    limits: {
        batchSize: 10,
        slugMinLength: 1,
        slugMaxLength: 50,
        expirationDays: 365,
        passwordFailures: 10,
        reportEmailDays: 30,
        reportDays: 365,
        trustDelayDays: 30,
        trustDays: 365,
        keyValidityMonths: 3,
        keyGraceDays: 30,
        statisticsDays: 365,
        unvisitedDays: 365
    },
    captcha: { enabled: true },
    analytics: { enabled: false, endpoint: "", projectId: "", environment: "", respectDnt: true },
    legal: {
        publisher: "Raven Association",
        contact: "contact@raven.test",
        host: "Raven Hosting, 1 Nest Street, Paris",
        country: "FR",
        jurisdiction: "Paris"
    },
    privacy: { hostedInEurope: false, gdpr: false, fullIpAddresses: false, logMasking: "full" },
    caller: { admin: false, capabilities: [], ...caller },
    updatedAt: null,
    ...( caller.admin ? { settings: ADMIN_SETTINGS } : {} )
} );

/**
 * Answers the destination of the links with a blank page, so following a link never leaves the suite.
 *
 * @param page Page of the test.
 * @author Claude
 */
export const serveTarget = ( page: Page ) =>
    page.route( "https://www.example.org/**", ( route ) => route.fulfill( { contentType: "text/html", body: "<title>Target</title>" } ) );

/**
 * Counts of a period of statistics ending today, the oldest day first: nothing but the given counts on the given
 * days before today.
 *
 * @param days Days of the period.
 * @param counts Count of a day, by the number of days before today.
 * @author Claude
 */
const dailyCounts = ( days: number, counts: Record<number, number> ) => Array.from( { length: days }, ( _, index ) => ( {
    date: new Date( Date.now() - ( ( days - 1 - index ) * 86_400_000 ) ).toISOString().slice( 0, 10 ),
    count: counts[ days - 1 - index ] ?? 0
} ) );

/**
 * Visits of a period as the API describes them: 4 visits today from Firefox on Linux, typed directly, and 5 visits
 * two days ago from Chrome on an Android phone, sent by LinkedIn.
 *
 * @param days Days of the period.
 * @author Claude
 */
const visitStatistics = ( days: number ) => ( {
    total: 9,
    daily: dailyCounts( days, { 0: 4, 2: 5 } ).map( ( day ) => ( { date: day.date, visits: day.count } ) ),
    browsers: [ { name: "chrome", visits: 5 }, { name: "firefox", visits: 4 } ],
    operatingSystems: [ { name: "android", visits: 5 }, { name: "linux", visits: 4 } ],
    devices: [ { name: "mobile", visits: 5 }, { name: "desktop", visits: 4 } ],
    referrers: { direct: 4, external: 5, hosts: [ { host: "linkedin.com", visits: 3 }, { host: "other", visits: 2 } ] }
} );

/**
 * Answers the statistics of a link and of the instance, for the period the request asks for, and writes down every
 * request as its path, its period and its key.
 *
 * @param page Page of the test.
 * @param requests List the requests are written into.
 * @author Claude
 */
export const serveStatistics = ( page: Page, requests: string[] = [] ) =>
    page.route( ( url ) => url.href.startsWith( API_URL ) && url.pathname.endsWith( "/statistics" ), async ( route ) =>
    {
        const url = new URL( route.request().url() );
        const days = Number( url.searchParams.get( "days" ) );
        const period = { days, from: dailyCounts( days, {} )[ 0 ]?.date, to: new Date().toISOString().slice( 0, 10 ) };
        const key = ( route.request().headers().authorization ?? "" ).replace( "Bearer ", "" );

        requests.push( `${ url.pathname }?days=${ days } ${ key }` );

        if ( url.pathname.startsWith( "/v1/link/" ) )
        {
            await route.fulfill( { json: { period, ...visitStatistics( days ) } } );

            return;
        }

        await route.fulfill( { json: {
            period,
            links: {
                total: 25,
                disabled: 2,
                reported: 1,
                trusted: 3,
                created: 6,
                createdDaily: dailyCounts( days, { 1: 6 } ).map( ( day ) => ( { date: day.date, links: day.count } ) )
            },
            pending: { reports: 1, trustRequests: 2 },
            visits: visitStatistics( days ),
            topLinks: [ { id: LINK_ID, slug: "docs", visits: 9 } ]
        } } );
    } );

/**
 * Opens the shortener, adds each address with the Enter key, then continues to the options.
 *
 * @param page Page of the test.
 * @param addresses Addresses to shorten.
 * @author Claude
 */
export const goToOptions = async ( page: Page, addresses: string[] ) =>
{
    const paste = page.getByLabel( "One or more addresses" );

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
 * Summary of the options, which holds the main create button: on a narrow screen a bar pinned to the bottom holds
 * another one.
 *
 * @param page Page of the test.
 * @author Claude
 */
export const summaryOf = ( page: Page ): Locator => page.getByRole( "complementary", { name: "Summary" } );

/**
 * Opens a section of the settings of the instance, which shows one at a time. Its name may carry the mark of a change
 * or of a field to fix.
 *
 * @param page Page of the test.
 * @param section Title of the section.
 * @author Claude
 */
export const openSettings = async ( page: Page, section: string ): Promise<void> =>
{
    const choice = page.getByRole( "combobox", { name: "Section", exact: true } );
    const entries = page.getByRole( "navigation", { name: "Go to a section of the settings" } );

    await choice.or( entries ).first().waitFor();

    if ( await choice.isVisible() )
    {
        const entry = choice.getByRole( "option", { name: section } );

        await choice.selectOption( await entry.getAttribute( "value" ) );
    }
    else
    {
        await entries.getByRole( "link", { name: section } ).click();
    }

    await expect( page.getByRole( "heading", { name: section, exact: true } ).first() ).toBeFocused();
};

/**
 * Test of the suite: any request to another host than the site that no `page.route()` answers is aborted, and fails
 * the test once it ends, so no spec ever reaches a real server and a missing mock names itself.
 * The features of the instance, which the shortener reads on every visit, answer an open instance unless a spec
 * routes `GET /v1/instance` itself: a route of the page wins over one of the context. In the same way, no report and
 * no trust request waits for the administrator, whose page reads both lists as soon as they sign in, and a link has
 * its visits, which its overview reads.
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
        await context.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: instanceBody() } ) );
        await context.route( `${ api( "/v1/link/*/statistics" ) }?*`, ( route ) => route.fulfill( { json: visitStatistics( 365 ) } ) );
        await context.route( `${ api( "/v1/report" ) }?*`, ( route ) => route.fulfill( { json: pageBody( [] ) } ) );
        await context.route( `${ api( "/v1/trust-request" ) }?*`, ( route ) => route.fulfill( { json: pageBody( [] ) } ) );

        await use( undefined );

        expect( escaped, "Requests no mock answered" ).toEqual( [] );
    }, { auto: true } ]
} );

export { expect };
