import type { Route } from "@playwright/test";
import { api, test, expect, linkBody, goToOptions, fulfillError, instanceBody, serveCaptcha } from "./fixtures.js";

/**
 * One day, in milliseconds.
 *
 * @author Claude
 */
const DAY_IN_MS = 86_400_000;

test( "Validates the options, sums them up, asks the consent again after a change of the documents, then sends them with every address", async ( { page, isMobile } ) =>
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

    await goToOptions( page, [ "https://www.example.org/guide", "https://docs.example.org/" ] );

    const summary = page.getByRole( "complementary", { name: "Summary" } );
    const tips = page.getByRole( "note" );
    const createButton = page.getByRole( "button", { name: "Create the 2 links" } );
    const consent = page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } );
    const invalidNotice = page.getByText( "Fill in or fix the options you turned on to continue." );

    await expect( page.getByText( "www.example.org", { exact: true } ) ).toBeVisible();
    await expect( page.getByText( "docs.example.org", { exact: true } ) ).toBeVisible();
    await expect( summary.getByText( "2 links, same options for all." ) ).toBeVisible();
    await expect( tips ).toHaveAccessibleName( "The raven's advice" );
    await expect( tips.getByRole( "listitem" ) ).toHaveCount( 2 );
    await expect( summary.getByText( "No options yet." ) ).toBeVisible();
    await expect( createButton ).toHaveAccessibleDescription( "Accept the legal documents to create links." );
    await expect( page.getByRole( "list", { name: "Legal documents" } ).getByRole( "link" ) ).toHaveCount( 3 );
    await expect( createButton ).toBeDisabled();

    if ( isMobile )
    {
        await page.getByRole( "button", { name: "Review and create" } ).click();
        await expect( consent ).toBeFocused();
    }

    await page.evaluate( () => localStorage.setItem( "raven:consent", "2020-01-01" ) );
    await page.getByRole( "button", { name: "Back to addresses" } ).click();
    await page.getByRole( "button", { name: "Continue to options" } ).click();

    const renewal = page.getByRole( "checkbox", { name: /^The legal documents changed on \d{1,2} [A-Z][a-z]+ \d{4}\. I have read and accept their new version/ } );

    await expect( renewal ).not.toBeChecked();
    await expect( createButton ).toHaveAccessibleDescription( "The legal documents changed: accept them again to create links." );
    await renewal.check();
    await expect( consent ).toBeChecked();
    await expect( createButton ).toBeEnabled();
    await expect( createButton ).not.toHaveAccessibleDescription( /./ );

    await page.getByRole( "checkbox", { name: "Password", exact: true } ).press( "Space" );
    await expect( page.getByText( "All the links created here share it. After 10 wrong tries, a visitor has to wait 15 minutes." ) ).toBeVisible();
    await expect( invalidNotice ).toBeVisible();
    await expect( createButton ).toBeDisabled();
    await expect( summary.getByText( "To complete" ) ).toBeVisible();

    const toComplete = summary.getByRole( "group", { name: "Options to complete" } );
    const password = page.getByRole( "textbox", { name: "Password", exact: true } );

    await toComplete.getByRole( "button", { name: "Password" } ).click();
    await expect( password ).toBeFocused();
    await page.getByRole( "button", { name: "Show the password" } ).click();
    const confirmation = page.getByRole( "textbox", { name: "Confirmation" } );

    await password.fill( "short" );
    await expect( password ).toHaveAttribute( "aria-invalid", "true" );
    await password.fill( "correct horse" );
    await confirmation.fill( "correct hose" );
    await expect( page.getByText( "The two passwords differ." ) ).toBeVisible();
    await confirmation.fill( "correct horse" );
    await expect( invalidNotice ).toBeHidden();
    await expect( tips.getByText( "Guard a private destination with a password. (applied)" ) ).toBeVisible();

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

    const noManagement = summary.getByText( "Without link management, you will not be able to change or delete what you create here." );

    await expect( noManagement ).toBeVisible();
    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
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
    await expect( page.getByText( "Every request is signed with a secret shown only once." ) ).toBeVisible();
    await service.selectOption( "Discord" );
    await expect( page.getByText( "This is not the address of a Discord webhook." ) ).toBeVisible();
    await expect( page.getByText( "Every request is signed with a secret shown only once." ) ).toBeHidden();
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
    await toComplete.getByRole( "button", { name: "MQTT broker" } ).click();
    await expect( brokerUrl ).toBeFocused();
    await brokerUrl.fill( "mqtts://broker.example.org:8883" );
    await expect( invalidNotice ).toBeVisible();
    await page.getByRole( "textbox", { name: "Topic" } ).fill( "raven/links" );
    await expect( invalidNotice ).toBeHidden();

    await expect( tips ).toHaveAccessibleName( "Your links are well protected." );
    await expect( summary.getByText( "2 events" ) ).toBeVisible();
    await expect( summary.getByText( "All events", { exact: true } ) ).toBeVisible();

    await createButton.click();
    await expect( page.getByText( "Both links are ready and the raven is on watch." ) ).toBeVisible();
    await expect( page.getByText( /A confirmation email is on its way to owner@example\.org for these links\./ ) ).toBeVisible();
    expect( requests.map( ( request ) => request.url ) ).toEqual( [ "https://www.example.org/guide", "https://docs.example.org/" ] );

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

test( "Remembers the acceptance of the legal documents until the reader withdraws it", async ( { page } ) =>
{
    await goToOptions( page, [ "https://www.example.org/guide" ] );

    const consent = page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } );
    const readConsent = () => page.evaluate( () => localStorage.getItem( "raven:consent" ) );

    await expect( consent ).not.toBeChecked();
    await consent.check();
    expect( await readConsent() ).not.toBeNull();

    await goToOptions( page, [ "https://www.example.org/guide" ] );
    await expect( consent ).toBeChecked();
    await expect( page.getByRole( "button", { name: "Create the link" } ) ).toBeEnabled();
    await consent.uncheck();
    await expect( page.getByRole( "button", { name: "Create the link" } ) ).toBeDisabled();
    expect( await readConsent() ).toBeNull();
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
    await expect( page.getByText( "Link creation is paused on this instance" ) ).toBeVisible();
    await page.goto( "/shorten", { waitUntil: "networkidle" } );
    await expect( page.getByText( "Link creation is paused" ) ).toBeVisible();

    await goToOptions( page, [ "https://www.example.org/guide" ] );

    const createButton = page.getByRole( "button", { name: "Create the link" } );
    const keyField = page.getByRole( "textbox", { name: "Administrator or access key" } );
    const apply = page.getByRole( "button", { name: "Apply" } );
    const advanced = page.getByRole( "button", { name: "Webhook and MQTT broker Advanced" } );

    await page.getByRole( "checkbox", { name: "I have read and accept the legal notice" } ).check();
    await expect( createButton ).toBeDisabled();
    await expect( createButton ).toHaveAccessibleDescription( "Only an administrator key can create links for now." );
    await expect( advanced ).toHaveCount( 0 );
    await expect( page.getByRole( "button", { name: "Administrator or access key" } ) ).toHaveAttribute( "aria-expanded", "true" );
    await expect( keyField ).toBeVisible();

    await keyField.fill( "not-a-key" );
    await apply.click();
    await expect( page.getByText( /^The server does not recognize this key as an administrator or access key\./ ) ).toBeVisible();

    await keyField.fill( accessKey );
    await apply.click();
    await expect( page.getByText( "Your access key goes with each link and lifts the checks it was granted." ) ).toBeVisible();
    await expect( page.getByText( "Your browser handles the anti-robot check" ) ).toHaveCount( 0 );
    await expect( createButton ).toBeDisabled();
    await page.getByRole( "button", { name: "Remove the key" } ).click();

    await keyField.fill( adminKey );
    await apply.click();
    await expect( page.getByText( "Administrator", { exact: true } ) ).toBeVisible();
    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
    await expect( page.getByText( "You applied the administrator key, so each link gets its own new key." ) ).toBeVisible();
    await expect( page.getByRole( "radio" ) ).toHaveCount( 0 );
    await advanced.click();
    await expect( page.getByRole( "heading", { name: "Webhook", exact: true } ) ).toBeVisible();
    await expect( createButton ).toBeEnabled();

    await createButton.click();
    await expect( page.getByRole( "heading", { level: 1, name: /Your link is ready/ } ) ).toBeVisible();
    expect( creations ).toEqual( [ { authorization: `Bearer ${ adminKey }`, captcha: undefined } ] );
} );
