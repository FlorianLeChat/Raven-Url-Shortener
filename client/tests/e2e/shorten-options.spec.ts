import { api, test, expect, linkBody, goToOptions, serveCaptcha } from "./fixtures.js";

/**
 * One day, in milliseconds.
 *
 * @author Claude
 */
const DAY_IN_MS = 86_400_000;

test( "Validates the options, sums them up, asks the consent again after a change of the documents, then sends them with every address", async ( { page } ) =>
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
    await expect( tips.getByRole( "listitem" ) ).toHaveCount( 3 );
    await expect( summary.getByText( "No options yet: plain short links." ) ).toBeVisible();
    await expect( createButton ).toHaveAccessibleDescription( "Accept the legal documents to create links." );
    await expect( page.getByRole( "list", { name: "Legal documents" } ).getByRole( "link" ) ).toHaveCount( 3 );
    await expect( createButton ).toBeDisabled();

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
    await expect( tips.getByText( "Guard a private destination with a password. (applied)" ) ).toBeVisible();
    await expect( invalidNotice ).toBeVisible();
    await expect( createButton ).toBeDisabled();
    await page.getByRole( "button", { name: "Show the password" } ).click();

    const password = page.getByRole( "textbox", { name: "Password", exact: true } );
    const confirmation = page.getByRole( "textbox", { name: "Confirmation" } );

    await password.fill( "short" );
    await expect( password ).toHaveAttribute( "aria-invalid", "true" );
    await password.fill( "correct horse" );
    await confirmation.fill( "correct hose" );
    await expect( page.getByText( "The two passwords differ." ) ).toBeVisible();
    await confirmation.fill( "correct horse" );
    await expect( invalidNotice ).toBeHidden();

    await page.getByRole( "checkbox", { name: "Expiry date" } ).press( "Space" );
    await page.getByRole( "button", { name: "1 week" } ).click();
    await expect( page.getByText( /^That is [A-Z][a-z]+day,? \d{1,2} [A-Z][a-z]+ \d{4} at \d{2}:\d{2}\.$/ ) ).toBeVisible();

    await page.getByRole( "checkbox", { name: "Visit limit" } ).press( "Space" );
    await page.getByLabel( "Number of visits" ).fill( "0" );
    await expect( invalidNotice ).toBeVisible();
    await page.getByLabel( "Number of visits" ).fill( "250" );
    await page.getByRole( "radio", { name: "Delete the link" } ).check();
    await expect( summary.getByText( "250 visits, then deleted" ) ).toBeVisible();

    const advanced = page.getByRole( "button", { name: "Webhook and MQTT broker Advanced" } );
    const webhook = page.getByRole( "checkbox", { name: "Webhook" } );
    const mqtt = page.getByRole( "checkbox", { name: "MQTT broker" } );

    await expect( advanced ).toHaveAttribute( "aria-expanded", "false" );
    await expect( webhook ).toBeHidden();
    await advanced.click();
    await expect( webhook ).toBeDisabled();
    await expect( mqtt ).toBeDisabled();
    await page.getByRole( "checkbox", { name: "Link management" } ).press( "Space" );
    await expect( tips.getByText( "Turn on link management to change or delete the links later, on this site or through the API. (applied)" ) ).toBeVisible();

    const reminder = page.getByRole( "textbox", { name: "Reminder email (optional)" } );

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
    await webhookUrl.fill( "https://hooks.example.org/raven" );
    await webhookEvents.getByRole( "checkbox", { name: "Link visited" } ).check();
    await webhookEvents.getByRole( "checkbox", { name: "Deletion" } ).check();

    await mqtt.press( "Space" );

    const brokerUrl = page.getByRole( "textbox", { name: "Broker address" } );

    await brokerUrl.fill( "mqtt://broker.example.org" );
    await expect( page.getByText( "The address must start with mqtts://" ) ).toBeVisible();
    await brokerUrl.fill( "mqtts://broker.example.org:8883" );
    await expect( invalidNotice ).toBeVisible();
    await page.getByRole( "textbox", { name: "Topic" } ).fill( "raven/links" );
    await expect( invalidNotice ).toBeHidden();

    await expect( tips ).toHaveAccessibleName( "A well-guarded nest. The raven approves." );
    await expect( summary.getByText( "2 events" ) ).toBeVisible();
    await expect( summary.getByText( "All events" ) ).toBeVisible();

    await createButton.click();
    await expect( page.getByText( "All 2 links are ready, and the raven is on watch." ) ).toBeVisible();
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
        webhookUrl: "https://hooks.example.org/raven",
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
