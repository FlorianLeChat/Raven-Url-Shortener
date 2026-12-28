import { fileURLToPath } from "node:url";
import { Recorder, serveSite } from "./recorder.js";
import { api, test, expect, LINK_ID, linkBody, pageBody, serveCaptcha, instanceBody } from "../e2e/fixtures.js";

/**
 * File of the README the recording replaces.
 *
 * @author Claude
 */
const PREVIEW_PATH = fileURLToPath( new URL( "../../../.gitlab/images/preview.webp", import.meta.url ) );

/**
 * Largest size of the preview, in bytes, so the README stays quick to open.
 *
 * @author Claude
 */
const MAX_SIZE = 5_000_000;

/**
 * Days the recording shows, fixed so two recordings look the same: the link is shortened on the first one, and the
 * administrator comes on the second one, once it has visits.
 *
 * @author Claude
 */
const CREATION_DAY = new Date( "2026-12-01T10:00:00Z" );
const REVIEW_DAY = new Date( "2026-12-28T10:00:00Z" );

/**
 * Length of a day in milliseconds.
 *
 * @author Claude
 */
const DAY = 86_400_000;

const ADMIN_KEY = "admin-key-0000000000000000000000000000000=";
const ADDRESS = "https://www.example.org/blog/2026/12/moving-our-servers-to-europe?utm_source=newsletter";
const EUROPE = linkBody( {
    url: ADDRESS,
    slug: "europe",
    createdAt: { date: "2026-12-01 10:00:00.000000", timezone: "UTC", timezone_type: 3 },
    trustRequest: null
} );

/**
 * Visits of the recorded link over a period ending on the day of the review: none before its creation, then a rise with
 * quieter weekends.
 *
 * @param days Days of the period.
 * @author Claude
 */
const statisticsBody = ( days: number ) =>
{
    const daily = Array.from( { length: days }, ( _, index ) =>
    {
        const date = new Date( REVIEW_DAY.getTime() - ( ( days - 1 - index ) * DAY ) );
        const age = Math.round( ( date.getTime() - CREATION_DAY.getTime() ) / DAY );
        const isWeekend = [ 0, 6 ].includes( date.getUTCDay() );
        const visits = age < 0 ? 0 : Math.round( ( 18 + ( 1.7 * age ) + ( 9 * Math.sin( age * 1.7 ) ) ) * ( isWeekend ? 0.5 : 1 ) );

        return { date: date.toISOString().slice( 0, 10 ), visits };
    } );
    const total = daily.reduce( ( sum, { visits } ) => sum + visits, 0 );

    /**
     * Shares the visits between names, the last one taking the rest.
     *
     * @param key Field that holds the name.
     * @param shares Share of each name.
     * @param whole Visits to share.
     */
    const split = ( key: "name" | "host", shares: Record<string, number>, whole = total ) =>
    {
        const names = Object.keys( shares );
        const counts = names.slice( 0, -1 ).map( ( name ) => Math.round( whole * ( shares[ name ] ?? 0 ) ) );
        const rest = whole - counts.reduce( ( sum, count ) => sum + count, 0 );

        return names.map( ( name, index ) => ( { [ key ]: name, visits: counts[ index ] ?? rest } ) );
    };
    const direct = Math.round( total * 0.4 );

    return {
        period: { days, from: daily[ 0 ]?.date, to: daily.at( -1 )?.date },
        total,
        daily,
        browsers: split( "name", { chrome: 0.55, firefox: 0.27, safari: 0.18 } ),
        operatingSystems: split( "name", { android: 0.42, windows: 0.36, linux: 0.22 } ),
        devices: split( "name", { mobile: 0.58, desktop: 0.42 } ),
        referrers: {
            direct,
            external: total - direct,
            hosts: split( "host", { "linkedin.com": 0.6, "other": 0.4 }, total - direct )
        }
    };
};

const LINKS = [
    { ...EUROPE, totalVisits: statisticsBody( 365 ).total },
    { ...linkBody( { id: "0193b6a0-0000-7000-8000-00000000bbbb", slug: "handbook", url: "https://docs.example.org/handbook", trusted: true } ), totalVisits: 862 },
    { ...linkBody( { id: "0193b6a0-0000-7000-8000-00000000cccc", slug: "meetup", url: "https://events.example.org/meetup/january" } ), totalVisits: 317 },
    { ...linkBody( { id: "0193b6a0-0000-7000-8000-00000000dddd", slug: "invoice", url: "https://login.example.net/account" } ), totalVisits: 96 }
];
const REPORT = {
    id: "0193b6a0-0000-7000-8000-00000000eeee",
    link: LINKS[ 3 ],
    email: "jane@example.org",
    reason: "This page copies the login form of my bank.",
    status: "pending",
    source: "visitor",
    createdAt: { date: "2026-12-27 16:20:00.000000", timezone: "UTC", timezone_type: 3 },
    reviewedAt: null,
    totalVisits: 96,
    suspectedUrl: null
};

test( "Records the preview of the README", async ( { page } ) =>
{
    const recorder = new Recorder( page );
    let isAdmin = false;
    let reports = [ REPORT ];

    await page.clock.setFixedTime( CREATION_DAY );
    await serveSite( page, process.env.PORT ?? "4317" );
    await serveCaptcha( page );
    await page.route( api( "/v1/instance" ), ( route ) => route.fulfill( { json: instanceBody( {}, { admin: isAdmin } ) } ) );
    await page.route( api( "/v1/slug" ), ( route ) => route.fulfill( { json: { available: true } } ) );
    await page.route( api( "/v1/link" ), ( route ) => route.fulfill( {
        status: 201,
        json: { ...EUROPE, options: { ...EUROPE.options, apiKey: "kY3n0QwV8pZ2rT5uX7aB9cD1eF4gH6jL0mN2oP8qR3s=" } }
    } ) );
    await page.route( `${ api( "/v1/link" ) }?*`, ( route ) => route.fulfill( { json: pageBody( LINKS ) } ) );
    await page.route( api( `/v1/link/${ LINK_ID }/manage` ), ( route ) => route.fulfill( { json: EUROPE } ) );
    await page.route( `${ api( "/v1/link/*/statistics" ) }?*`, ( route ) => route.fulfill( {
        json: statisticsBody( Number( new URL( route.request().url() ).searchParams.get( "days" ) ) )
    } ) );
    await page.route( `${ api( "/v1/report" ) }?*`, ( route ) => route.fulfill( { json: pageBody( reports ) } ) );
    await page.route( api( "/v1/report/*" ), async ( route ) =>
    {
        reports = [];
        await route.fulfill( { json: { ...REPORT, status: "accepted" } } );
    } );

    await page.goto( "/shorten", { waitUntil: "networkidle" } );
    await recorder.hold( 600 );
    await recorder.click( page.getByLabel( "One or more addresses" ) );
    await page.getByLabel( "One or more addresses" ).fill( ADDRESS );
    await recorder.hold( 500 );
    await page.keyboard.press( "Enter" );
    await expect( page.getByLabel( "Ending for address 1" ) ).toBeVisible();
    await recorder.hold( 500 );
    await recorder.click( page.getByLabel( "Ending for address 1" ) );
    await recorder.type( "europe" );
    await recorder.hold( 500 );
    await recorder.click( page.getByRole( "button", { name: "Continue to options" } ) );
    await expect( page.getByRole( "heading", { level: 1, name: "Link options" } ) ).toBeFocused();
    await recorder.hold( 800 );
    await recorder.click( page.getByRole( "checkbox", { name: "I have read and accept" } ) );
    await recorder.hold( 300 );
    await recorder.click( page.getByRole( "complementary", { name: "Summary" } ).getByRole( "button", { name: /^Create the link/ } ) );
    await expect( page.getByRole( "heading", { level: 1, name: /Your link is ready/ } ) ).toBeFocused();

    const qrCode = page.getByRole( "img", { name: /^QR code for / } );

    await expect( qrCode ).toBeVisible();
    await recorder.scrollTo( qrCode );
    await recorder.hold( 1700 );

    isAdmin = true;
    await page.clock.setFixedTime( REVIEW_DAY );
    await page.goto( "/manage", { waitUntil: "networkidle" } );
    await page.getByText( "I run this instance" ).click();
    await page.getByRole( "textbox", { name: "Administrator key" } ).fill( ADMIN_KEY );
    await page.getByRole( "button", { name: "Open the links" } ).click();
    await expect( page.getByRole( "tab", { name: "To review (1)" } ) ).toBeVisible();
    await expect( page.getByRole( "button", { name: "Manage europe" } ) ).toBeVisible();
    await recorder.hold( 700 );
    await recorder.click( page.getByRole( "button", { name: "Manage europe" } ) );
    await expect( page.getByRole( "heading", { level: 1, name: "Under the raven's eye. Manage europe" } ) ).toBeVisible();
    await expect( qrCode ).toBeVisible();
    await recorder.hold( 400 );
    await recorder.click( page.getByRole( "tab", { name: "Statistics" } ) );
    await expect( page.getByText( "Busiest day" ) ).toBeVisible();
    await recorder.hold( 600 );
    await recorder.scrollTo( page.getByRole( "slider", { name: "Visits per day" } ) );
    await recorder.hold( 1500 );
    await recorder.click( page.getByRole( "button", { name: "Back to the search" } ) );
    await recorder.click( page.getByRole( "tab", { name: "To review (1)" } ) );

    const row = page.getByRole( "region", { name: "Reports" } ).getByRole( "listitem" ).filter( { hasText: "invoice" } );

    await expect( row ).toBeVisible();
    await recorder.hold( 1000 );
    await recorder.click( row.getByRole( "button", { name: "Disable the link" } ) );

    const confirmation = row.getByRole( "group" ).getByRole( "button", { name: "Disable the link" } );

    await expect( confirmation ).toBeEnabled();
    await recorder.hold( 400 );
    await recorder.click( confirmation );
    await expect( page.getByText( "Report accepted: invoice is disabled." ) ).toBeVisible();
    await recorder.hold( 1800 );

    const { duration, size } = await recorder.save( PREVIEW_PATH );

    console.log( `Preview: ${ duration / 1000 } s, ${ Math.round( size / 1000 ) } kB` );
    expect( size ).toBeLessThan( MAX_SIZE );
} );
