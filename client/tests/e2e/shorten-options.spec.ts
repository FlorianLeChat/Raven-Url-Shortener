import type { Route } from "@playwright/test";
import { api, test, expect, linkBody, summaryOf, goToOptions, fulfillError, instanceBody, serveCaptcha } from "./fixtures.js";

/**
 * One day, in milliseconds.
 *
 * @author Claude
 */
const DAY_IN_MS = 86_400_000;

test( "Validates the options, sums them up, remembers the consent until the reader withdraws it or the documents change, then sends them with every address", async ( { page, isMobile } ) =>
{
    const requests: Record<string, unknown>[] = [];

    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const body = route.request().postDataJSON() as { url: string };

        requests.push( body );
        await route.fulfill( { status: 201, json: linkBody( {
            url: body.url,
            slug: `link-${ requests.length }`,
            options: { reminder: { email: "owner@example.org", confirmed: false } }
        } ) } );
    } );

    const addresses = [ "https://www.example.org/guide", "https://docs.example.org/" ];

    await goToOptions( page, addresses );

    const summary = page.getByRole( "complementary", { name: "Summary" } );
    const createButton = summaryOf( page ).getByRole( "button", { name: "Create the 2 links" } );
    const consent = page.getByRole( "checkbox", { name: "I have read and accept" } );
    const invalidNotice = page.getByText( "Complete or fix the options you turned on." );
    const readConsent = () => page.evaluate( () => localStorage.getItem( "raven:consent" ) );

    await expect( page.getByText( "www.example.org", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "docs.example.org", { exact: true } ) ).toBeVisible();
    await expect( summary.getByText( "Link management", { exact: true } ) ).toBeVisible();
    await expect( summary.getByText( "One for all", { exact: true } ) ).toBeVisible();
    await expect( createButton ).toHaveAccessibleDescription( "Accept the legal documents." );
    await expect( consent ).toHaveAccessibleDescription( /Legal notice.*Terms.*Privacy/ );
    await expect( summary.getByRole( "list" ).getByRole( "link" ) ).toHaveCount( 3 );

    if ( isMobile )
    {
        await page.getByRole( "button", { name: "Review and create" } ).click();
        await expect( consent ).toBeFocused();
        await consent.blur();
    }

    await createButton.click();
    await expect( consent ).toBeFocused();

    await summary.getByRole( "link", { name: "Legal notice" } ).click();
    await page.getByRole( "link", { name: "Back to creating your links" } ).click();
    await expect( createButton ).toBeVisible();

    await page.evaluate( () => localStorage.setItem( "raven:consent", "2020-01-01" ) );
    await page.getByRole( "button", { name: "Back to addresses" } ).click();
    await page.getByRole( "button", { name: "Continue to options" } ).click();

    const renewal = page.getByRole( "checkbox", { name: /^The legal documents changed on \d{1,2} [A-Z][a-z]+ \d{4}\. I have read and accept the new version/ } );

    await expect( renewal ).not.toBeChecked();
    await expect( createButton ).toHaveAccessibleDescription( "Accept the new version of the legal documents." );
    await renewal.check();
    await expect( consent ).toBeChecked();
    await expect( createButton ).not.toHaveAccessibleDescription( /./ );

    await page.evaluate( () => sessionStorage.clear() );
    await goToOptions( page, addresses );
    await expect( consent ).toBeChecked();
    await expect( createButton ).not.toHaveAccessibleDescription( /./ );
    await consent.uncheck();
    await expect( createButton ).toHaveAccessibleDescription( "Accept the legal documents." );
    expect( await readConsent() ).toBeNull();
    await consent.check();
    expect( await readConsent() ).not.toBeNull();

    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
    await expect( summary.getByText( "No options", { exact: true } ) ).toBeVisible();

    await page.getByRole( "checkbox", { name: "Password", exact: true } ).press( "Space" );
    await expect( page.getByText( "10 wrong tries per visitor every 15 minutes." ) ).toBeVisible();
    await expect( invalidNotice ).toBeVisible();
    const toComplete = summary.getByRole( "button", { name: "To complete: Password" } );
    const password = page.getByRole( "textbox", { name: "Password", exact: true } );

    await createButton.click();
    await expect( password ).toBeFocused();
    await expect( password ).toHaveAttribute( "aria-invalid", "true" );

    await toComplete.click();
    await expect( password ).toBeFocused();
    await page.getByRole( "button", { name: "Show the password" } ).first().click();
    const confirmation = page.getByRole( "textbox", { name: "Confirm the password" } );

    await password.fill( "short" );
    await expect( password ).toHaveAttribute( "aria-invalid", "true" );
    await password.fill( "correct horse" );
    await confirmation.fill( "correct hose" );
    await expect( page.getByText( "The two passwords differ." ) ).toBeVisible();
    await confirmation.fill( "correct horse" );
    await expect( invalidNotice ).toBeHidden();

    await page.getByRole( "checkbox", { name: "Expiry date" } ).press( "Space" );
    await page.getByRole( "button", { name: "1 year" } ).click();
    await expect( invalidNotice ).toBeHidden();
    await page.getByRole( "button", { name: "1 week" } ).click();
    await expect( page.getByText( /^That is [A-Z][a-z]+day,? \d{1,2} [A-Z][a-z]+ \d{4} at \d{2}:\d{2}\.$/ ) ).toBeVisible();

    await page.getByRole( "checkbox", { name: "Visit limit" } ).press( "Space" );
    await page.getByLabel( "Number of visits" ).fill( "0" );
    await expect( invalidNotice ).toBeVisible();
    await page.getByLabel( "Number of visits" ).fill( "250" );
    await page.getByRole( "radio", { name: "Delete the link" } ).check();
    await expect( summary.getByText( "250 visits, then deleted" ) ).toBeVisible();

    await expect( summary.getByRole( "button", { name: "Administrator or access key" } ) ).toHaveAttribute( "aria-expanded", "false" );

    const advanced = page.getByRole( "button", { name: "Webhook and MQTT broker Advanced" } );
    const webhook = page.getByRole( "checkbox", { name: "Webhook" } );
    const mqtt = page.getByRole( "checkbox", { name: "MQTT broker" } );

    await expect( advanced ).toHaveAttribute( "aria-expanded", "false" );
    await expect( webhook ).toBeHidden();
    await advanced.click();
    await expect( webhook ).toBeDisabled();
    await expect( mqtt ).toBeDisabled();

    const noManagement = summary.getByText( "Without a management key, you will never be able to change or delete these links." );

    await expect( noManagement ).toBeVisible();
    await summary.getByRole( "button", { name: "Turn on link management" } ).click();
    await expect( page.getByRole( "checkbox", { name: "Link management" } ) ).toBeChecked();
    await expect( summary.getByRole( "heading", { name: "Summary" } ) ).toBeFocused();
    await expect( noManagement ).toBeHidden();

    const reminder = page.getByRole( "textbox", { name: "Reminder email (optional)" } );

    await expect( page.getByRole( "radio", { name: "One new key for all" } ) ).toBeChecked();
    await expect( summary.getByText( "One for all" ) ).toBeVisible();
    await page.getByRole( "radio", { name: "One new key per link" } ).check();
    await expect( summary.getByText( "One per link" ) ).toBeVisible();

    await reminder.fill( "owner" );
    await expect( reminder ).toHaveAttribute( "aria-invalid", "true" );
    await expect( page.getByText( "Enter an email address, such as name@example.org." ) ).toBeVisible();
    await reminder.fill( "owner@example.org" );
    await expect( summary.getByText( "Yes, with reminders" ) ).toBeVisible();

    await webhook.press( "Space" );

    const webhookUrl = page.getByRole( "textbox", { name: "HTTPS address" } );
    const webhookEvents = page.getByRole( "group", { name: "Events received" } );

    await webhookUrl.fill( "http://hooks.example.org" );
    await expect( webhookUrl ).toHaveAttribute( "aria-invalid", "true" );
    await expect( page.getByText( "The address must start with https://" ) ).toBeVisible();
    const service = page.getByRole( "combobox", { name: "Service" } );

    await webhookUrl.fill( "https://hooks.example.org/raven" );
    await expect( page.getByText( "Each request is signed with a secret shown once." ) ).toBeVisible();
    await service.selectOption( "Discord" );
    await expect( page.getByText( "This is not the address of a Discord webhook." ) ).toBeVisible();
    await expect( page.getByText( "Each request is signed with a secret shown once." ) ).toBeHidden();
    await webhookUrl.fill( "https://discord.com/api/webhooks/123/abc" );
    await expect( webhookUrl ).toHaveAttribute( "aria-invalid", "false" );
    await expect( webhookEvents.getByRole( "radio", { name: "All events" } ) ).toBeChecked();
    await webhookEvents.getByRole( "radio", { name: "Choose the events" } ).check();

    const eventBoxes = webhookEvents.getByRole( "checkbox" );

    for ( const box of await eventBoxes.all() )
    {
        await expect( box ).toBeChecked();
    }

    for ( let index = await eventBoxes.count() - 1; index > 0; index-- )
    {
        await eventBoxes.nth( index ).uncheck();
    }

    await expect( eventBoxes.first() ).toBeDisabled();
    await webhookEvents.getByRole( "checkbox", { name: "Deletion" } ).check();

    await mqtt.press( "Space" );

    const brokerUrl = page.getByRole( "textbox", { name: "Broker address" } );

    await brokerUrl.fill( "mqtt://broker.example.org" );
    await expect( page.getByText( "The address must start with mqtts://" ) ).toBeVisible();
    await advanced.click();
    await summary.getByRole( "button", { name: "To fix: MQTT broker" } ).click();
    await expect( brokerUrl ).toBeFocused();
    await brokerUrl.fill( "mqtts://broker.example.org:8883" );
    await expect( invalidNotice ).toBeVisible();
    await page.getByRole( "textbox", { name: "Topic" } ).fill( "raven/links" );
    await expect( invalidNotice ).toBeHidden();

    await expect( summary.getByText( "2 events" ) ).toBeVisible();
    await expect( summary.getByText( "All events", { exact: true } ) ).toBeVisible();

    await createButton.click();
    await expect( page.getByText( "The raven is on watch." ) ).toBeVisible();
    await expect( page.getByText( /Confirm the reminders within 7 days, from the email sent to owner@example\.org\./ ) ).toBeVisible();
    expect( requests.map( ( request ) => request.url ) ).toEqual( addresses );

    const [ { options, captcha } ] = requests as { options: Record<string, unknown>; captcha: string }[];
    const expiresIn = Date.parse( options.expiresAt as string ) - Date.now();

    expect( captcha ).toEqual( expect.any( String ) );
    expect( requests[ 1 ] ).toMatchObject( { options } );
    expect( expiresIn ).toBeGreaterThan( 7 * DAY_IN_MS );
    expect( expiresIn ).toBeLessThan( 7 * DAY_IN_MS + 2 * 3_600_000 );
    expect( options ).toEqual( {
        password: "correct horse",
        expiresAt: expect.any( String ) as unknown,
        maxVisits: 250,
        maxVisitsAction: "delete",
        apiManagement: true,
        reminderEmail: "owner@example.org",
        webhookUrl: "https://discord.com/api/webhooks/123/abc",
        webhookFormat: "discord",
        webhookEvents: [ "link.visited", "link.deleted" ],
        mqttUrl: "mqtts://broker.example.org:8883",
        mqttTopic: "raven/links",
        mqttEvents: [],
        mqttUsername: "",
        mqttPassword: ""
    } );
} );

test( "Creates a plain link from the bar at the bottom of a phone once the legal documents were accepted", async ( { page, isMobile } ) =>
{
    test.skip( !isMobile, "The bar shows on narrow screens only." );

    await serveCaptcha( page );
    await page.route( api( "/v1/link" ), ( route ) => route.fulfill( { status: 201, json: linkBody() } ) );
    await goToOptions( page, [ "https://www.example.org/guide" ] );

    await page.getByRole( "button", { name: "Review and create" } ).click();
    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await page.evaluate( () => sessionStorage.clear() );
    await goToOptions( page, [ "https://www.example.org/guide" ] );

    const create = page.getByRole( "button", { name: "Create the link" } ).last();

    await expect( create ).not.toHaveAccessibleDescription( /./ );
    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
    await expect( create ).toHaveAccessibleDescription( /^Without a management key/ );
    await expect( create ).toBeInViewport();
    await create.click();
    await expect( page.getByRole( "heading", { level: 1, name: /Your link is ready$/ } ) ).toBeVisible();
} );

test( "Pauses the creation on a closed instance until an administrator key is applied in the summary, then sends the key instead of the anti-robot check", async ( { page } ) =>
{
    const adminKey = "admin-key-0000000000000000000000000000000=";
    const accessKey = "access-key-000000000000000000000000000000=";
    const closed = { linkCreation: false, webhooks: false, mqtt: false };
    const creations: { authorization: string | undefined; captcha: unknown }[] = [];

    await page.route( api( "/v1/instance" ), async ( route: Route ) =>
    {
        const { authorization, "x-rvn-api-key": headerKey } = route.request().headers();

        if ( authorization === `Bearer ${ adminKey }` )
        {
            await route.fulfill( { json: instanceBody( closed, { admin: true } ) } );
        }
        else if ( authorization !== undefined )
        {
            await fulfillError( route, 400, "This endpoint does not read the \"Authorization\" HTTP header. Remove it." );
        }
        else if ( headerKey === accessKey )
        {
            await route.fulfill( { json: instanceBody( closed, { capabilities: [ "captcha_bypass" ] } ) } );
        }
        else if ( headerKey === undefined )
        {
            await route.fulfill( { json: instanceBody( closed ) } );
        }
        else
        {
            await fulfillError( route, 403, "Access denied: the \"X-RVN-Api-Key\" HTTP header is missing or holds no valid key." );
        }
    } );
    await page.route( api( "/v1/link" ), async ( route ) =>
    {
        const { captcha } = route.request().postDataJSON() as { captcha?: string };

        creations.push( { authorization: route.request().headers().authorization, captcha } );
        await route.fulfill( { status: 201, json: linkBody() } );
    } );

    await page.goto( "/", { waitUntil: "networkidle" } );
    await expect( page.getByText( "Link creation is paused" ) ).toBeVisible();
    await page.goto( "/shorten", { waitUntil: "networkidle" } );
    await expect( page.getByText( "Link creation is paused" ) ).toBeVisible();
    await expect( page.getByText( "The nest is empty." ) ).toHaveCount( 0 );

    await goToOptions( page, [ "https://www.example.org/guide" ] );

    const createButton = summaryOf( page ).getByRole( "button", { name: "Create the link" } );
    const keyField = page.getByRole( "textbox", { name: "Administrator or access key" } );
    const apply = page.getByRole( "button", { name: "Apply" } );
    const advanced = page.getByRole( "button", { name: "Webhook and MQTT broker Advanced" } );

    await page.getByRole( "checkbox", { name: "I have read and accept" } ).check();
    await expect( createButton ).toHaveAccessibleDescription( "Only an administrator key can create links for now." );
    await expect( advanced ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Administrator or access key" } ) ).toHaveAttribute( "aria-expanded", "true" );
    await createButton.click();
    await expect( keyField ).toBeFocused();

    await keyField.fill( "not-a-key" );
    await apply.click();
    await expect( page.getByText( /^This is not an administrator or access key\./ ) ).toBeVisible();

    await keyField.fill( accessKey );
    await apply.click();
    await expect( page.getByText( "It applies to every link and lifts the limits it covers." ) ).toBeVisible();
    await expect( page.getByText( "Anti-robot check by ALTCHA, without a third-party service" ) ).toHaveCount( 0 );
    await expect( createButton ).toHaveAccessibleDescription( "Only an administrator key can create links for now." );
    await page.getByRole( "button", { name: "Remove the key" } ).click();

    await keyField.fill( adminKey );
    await apply.click();
    await expect( page.getByText( "Administrator", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "With the administrator key, each link gets its own key." ) ).toBeVisible();
    await expect( page.getByRole( "radio" ) ).toHaveCount( 0 );
    await advanced.click();
    await expect( page.getByRole( "heading", { name: "Webhook", exact: true } ) ).toBeVisible();
    await createButton.click();
    await expect( page.getByRole( "heading", { level: 1, name: /Your link is ready/ } ) ).toBeVisible();
    expect( creations ).toEqual( [ { authorization: `Bearer ${ adminKey }`, captcha: undefined } ] );
} );
