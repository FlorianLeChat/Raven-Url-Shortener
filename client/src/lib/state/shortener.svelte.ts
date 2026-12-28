import { access } from "./access.svelte.js";
import { isEmail } from "#lib/utils/text.js";
import { solveCaptcha } from "#lib/api/captcha.js";
import { isOwnShortUrl } from "#lib/utils/links.js";
import { isSuspectedUrl } from "#lib/utils/safe-browsing.js";
import { createLink, isSlugAvailable } from "#lib/api/links.js";
import { PASSWORD_BYTES, MAX_VISITS_RANGE } from "#lib/config/shortener.js";
import { findMqttProblem, findWebhookProblem } from "#lib/utils/destinations.js";
import { readAddressDraft, type AddressDraft } from "#lib/utils/address-draft.js";
import { expirationIn, expirationRange, isExpirationAccepted } from "#lib/utils/expiration.js";
import { isSlugAccepted, splitAddresses, findAddressProblem, type AddressProblem } from "#lib/utils/url.js";
import type {
    Link,
    ApiError,
    LinkEvent,
    LinkInput,
    ManagementKey,
    WebhookFormat,
    MaxVisitsAction,
    LinkOptionsInput
} from "#lib/api/types.js";

/**
 * Status of the API refusing an address that leads back to the shortener itself ("I'm a teapot").
 *
 * @author Claude
 */
const SELF_REFERENCE_STATUS = 418;

/**
 * Statuses of the API refusing the key a link joins: no longer valid, or at its cap of links.
 *
 * @author Claude
 */
const KEY_REFUSALS = [ 403, 409 ];

/**
 * Turns the local value of a `datetime-local` field into the ISO 8601 instant the API expects.
 *
 * @param value Local date and time, as `YYYY-MM-DDTHH:mm`.
 * @author Claude
 */
const toIsoDate = ( value: string ): string => new Date( value ).toISOString();

/**
 * Key that manages the links: a new one for all of them, a new one per link, or one the reader already holds.
 *
 * @author Claude
 */
export type KeyChoice = "shared" | "each" | "existing";

/**
 * Steps of the shortening flow.
 *
 * @author Claude
 */
export type Step = "addresses" | "options" | "results";

/**
 * One address of the first step, with its optional custom slug, and the last slug the API said another link holds.
 *
 * @author Claude
 */
export type AddressRow = {
    id: number;
    url: string;
    slug: string;
    takenSlug: string | null;
};

/**
 * Problem of an address row: one the API would refuse without a request, a short link of this site, or a custom slug
 * another link holds.
 *
 * @author Claude
 */
export type RowProblem = AddressProblem | "self" | "taken";

/**
 * Outcome of one address after the submission. A failure keeps the translated message of the API,
 * or a machine-readable code (`network`, `captcha`, or `key` when the key the reader holds was refused) the component
 * maps to a message. `isSelfReference` marks an
 * address the API refused for leading back to the shortener itself, which the results show apart, and `isSuspected`
 * one Google Safe Browsing suspects, whose message credits Google. `apiKey` is the new
 * management key of the link, which only the answer creating the first link of a shared key carries. `joined` tells a
 * link that joined a key the reader holds.
 *
 * @author Claude
 */
export type LinkResult = {
    row: AddressRow;
    link: Link | null;
    apiKey: string | null;
    joined: boolean;
    error: string | null;
    errorCode: "network" | "captcha" | "key" | null;
    isSelfReference: boolean;
    isSuspected: boolean;
};

/**
 * Key of one submission, settled when it starts: whether the links share a new key, and the key the reader holds when
 * they join it.
 *
 * @author Claude
 */
type KeyPlan = { isShared: boolean; heldKey: string | null };

/**
 * Options of the second step, applied to every address of the submission.
 *
 * @author Claude
 */
class LinkOptions
{
    /** Whether a password protects the links. */
    passwordEnabled = $state( false );

    /** Password the visitors type before the redirection. */
    password = $state( "" );

    /** Confirmation of the password. */
    passwordConfirmation = $state( "" );

    /** Whether the links expire. */
    expirationEnabled = $state( false );

    /** Expiration date as a `datetime-local` value, in the reader's time zone. */
    expiresAt = $state( "" );

    /** Whether a visit limit applies. */
    maxVisitsEnabled = $state( false );

    /** Visit limit. */
    maxVisits = $state( 100 );

    /** What happens once the limit is reached. */
    maxVisitsAction = $state<MaxVisitsAction>( "expire" );

    /** Whether the links get an API key, on by default: a link created without one can never be changed. */
    apiManagement = $state( true );

    /** Key the reader picked for the links, which `Shortener.keyChoice` narrows to what applies. */
    keyChoice = $state<KeyChoice>( "shared" );

    /** Key the reader already holds and the API recognized, `null` until then. */
    existingKey = $state<ManagementKey & { key: string } | null>( null );

    /**
     * Whether the links join a key the reader already holds. The administrator API key takes the header it travels in,
     * so it rules it out.
     */
    joinsExistingKey = $derived( this.apiManagement && this.keyChoice === "existing" && !access.isAdmin );

    /** Whether the reader changed an option, the management with a new key being the only one on at first. */
    isChanged = $derived.by( () =>
    {
        const { apiManagement, ...others } = this.toInput( false ) ?? {};

        return apiManagement !== true || this.keyChoice !== "shared" || Object.keys( others ).length > 0;
    } );

    /** Whether the links get a new key, which takes the reminder address, the webhook and the broker. */
    hasNewKey = $derived( this.apiManagement && !this.joinsExistingKey );

    /** Address reminded before the API keys expire, once confirmed; empty for no reminder. */
    reminderEmail = $state( "" );

    /** Whether the events go to a webhook. */
    webhookEnabled = $state( false );

    /** Service the webhook belongs to, the reader's own endpoint by default. */
    webhookFormat = $state<WebhookFormat>( "generic" );

    /** HTTPS address of the webhook. */
    webhookUrl = $state( "" );

    /** Events the webhook receives; empty means every event. */
    webhookEvents = $state<LinkEvent[]>( [] );

    /** Whether the events go to an MQTT broker. */
    mqttEnabled = $state( false );

    /** `mqtts://` address of the broker. */
    mqttUrl = $state( "" );

    /** Topic the events are published under. */
    mqttTopic = $state( "" );

    /** Username of the broker. */
    mqttUsername = $state( "" );

    /** Password of the broker. */
    mqttPassword = $state( "" );

    /** Events the broker receives; empty means every event. */
    mqttEvents = $state<LinkEvent[]>( [] );

    /** Whether the webhook and the MQTT broker, folded by default, are shown. */
    showsAdvanced = $state( false );

    /** Problem of the password section, checked like the API does: UTF-8 bytes, then the confirmation. */
    passwordProblem = $derived.by( (): "length" | "mismatch" | null =>
    {
        const bytes = new TextEncoder().encode( this.password ).length;

        if ( !this.passwordEnabled )
        {
            return null;
        }

        if ( bytes < PASSWORD_BYTES.min || bytes > PASSWORD_BYTES.max )
        {
            return "length";
        }

        return this.password === this.passwordConfirmation ? null : "mismatch";
    } );

    /** Problem of the expiration section: the API accepts a date from tomorrow to the limit of the instance. */
    expirationProblem = $derived.by( (): "missing" | "range" | null =>
    {
        if ( !this.expirationActive )
        {
            return null;
        }

        if ( this.expiresAt === "" )
        {
            return "missing";
        }

        const time = Date.parse( this.expiresAt );
        const isInRange = isExpirationAccepted( time, access.expirationDays );

        return isInRange ? null : "range";
    } );

    /** Problem of the visit limit section. */
    maxVisitsProblem = $derived.by( (): "range" | null =>
    {
        const isWhole = Number.isInteger( this.maxVisits );
        const isInRange = this.maxVisits >= MAX_VISITS_RANGE.min && this.maxVisits <= MAX_VISITS_RANGE.max;

        return this.maxVisitsEnabled && !( isWhole && isInRange ) ? "range" : null;
    } );

    /** Problem of the reminder address, which the link management carries: it needs a local part and a domain. */
    reminderProblem = $derived( this.reminderActive && !isEmail( this.reminderEmail ) ? "email" : null );

    /** Problem of the webhook section: only an HTTPS address is accepted, one of the service chosen. */
    webhookProblem = $derived( this.webhookActive ? findWebhookProblem( this.webhookFormat, this.webhookUrl ) : null );

    /** Problem of the MQTT section: a `mqtts://` address and a topic are both required. */
    mqttProblem = $derived( this.mqttActive ? findMqttProblem( this.mqttUrl, this.mqttTopic ) : null );

    /** Earliest expiration date the API accepts, as a `datetime-local` value. */
    get expirationMin(): string
    {
        return expirationRange( access.expirationDays ).min;
    }

    /** Latest expiration date the API accepts, as a `datetime-local` value. */
    get expirationMax(): string
    {
        return expirationRange( access.expirationDays ).max;
    }

    /** Whether the reminder address is sent: it needs a new key, since one the reader holds keeps its own. */
    get reminderActive(): boolean
    {
        return this.hasNewKey && this.reminderEmail.trim() !== "";
    }

    /** Whether the links expire: a date chosen before the reader took their administrator key back is not sent. */
    get expirationActive(): boolean
    {
        return this.expirationEnabled && access.canUseExpiration;
    }

    /** Whether the webhook is sent: it needs a new key, as the reminder address does. */
    get webhookActive(): boolean
    {
        return this.hasNewKey && this.webhookEnabled;
    }

    /** Whether the MQTT broker is sent: it needs a new key, as the reminder address does. */
    get mqttActive(): boolean
    {
        return this.hasNewKey && this.mqttEnabled;
    }

    /** Whether every enabled section holds values the API accepts. */
    isValid = $derived(
        this.passwordProblem === null
        && this.expirationProblem === null
        && this.maxVisitsProblem === null
        && this.reminderProblem === null
        && this.webhookProblem === null
        && this.mqttProblem === null
    );

    /**
     * Sets the expiration date a number of days from now, rounded up to the next hour.
     *
     * @param days Days from now.
     */
    setExpirationIn( days: number )
    {
        this.expirationEnabled = true;
        this.expiresAt = expirationIn( days, access.expirationDays );
    }

    /**
     * Builds the `options` object of the request from the enabled sections only. A link joining a key leaves out what
     * belongs to that key, since sending it would change it for every link of the key.
     *
     * @param joinsKey Whether the link joins an existing key.
     * @returns The options, or `undefined` when none is enabled.
     */
    toInput( joinsKey: boolean ): LinkOptionsInput | undefined
    {
        const input: LinkOptionsInput = {};

        if ( this.passwordEnabled )
        {
            input.password = this.password;
        }

        if ( this.expirationActive && this.expiresAt !== "" )
        {
            input.expiresAt = toIsoDate( this.expiresAt );
        }

        if ( this.maxVisitsEnabled )
        {
            input.maxVisits = this.maxVisits;
            input.maxVisitsAction = this.maxVisitsAction;
        }

        if ( this.apiManagement && !joinsKey )
        {
            input.apiManagement = true;
        }

        if ( this.reminderActive && !joinsKey )
        {
            input.reminderEmail = this.reminderEmail.trim();
        }

        if ( this.webhookActive && !joinsKey )
        {
            input.webhookUrl = this.webhookUrl.trim();
            input.webhookFormat = this.webhookFormat;
            input.webhookEvents = this.webhookEvents;
        }

        if ( this.mqttActive && !joinsKey )
        {
            input.mqttUrl = this.mqttUrl.trim();
            input.mqttTopic = this.mqttTopic.trim();
            input.mqttEvents = this.mqttEvents;
            input.mqttUsername = this.mqttUsername;
            input.mqttPassword = this.mqttPassword;
        }

        return Object.keys( input ).length > 0 ? input : undefined;
    }
}

/**
 * State of the shortening flow: the addresses, the options and the results of the submission.
 *
 * @author Claude
 */
class Shortener
{
    /** Current step. */
    step = $state<Step>( "addresses" );

    /** Addresses to shorten. */
    rows = $state<AddressRow[]>( [] );

    /** Options shared by every address. */
    options = $state( new LinkOptions() );

    /** Outcome of each address once submitted. */
    results = $state<LinkResult[]>( [] );

    /** Number of requests answered during the current submission, for the progress label. */
    progress = $state( 0 );

    /** Whether a submission is running. */
    submitting = $state( false );

    /** Whether the reader tried to continue, which reveals the problems of empty rows too. */
    attempted = $state( false );

    /** Whether the reader pressed the create button too early, which reveals the options left empty too. */
    pressedEarly = $state( false );

    /**
     * Whether the first step asks for the acceptance of the legal documents, once the reader wanted to create the links
     * from there. It outlives the step, so the box is still there when they come back from reading the documents.
     */
    asksConsent = $state( false );

    /** Text of the field above the list, which keeps the addresses the list had no room for, for the next submission. */
    draft = $state( "" );

    /**
     * Rows removed last, one by one or by "Clear all", with their former place, kept until the reader adds an address
     * or removes another one, so the removal can be undone.
     */
    removedRows = $state<{ row: AddressRow; index: number }[]>( [] );

    /** Position of the failed link being sent again, or `null`. */
    retrying = $state<number | null>( null );

    /** Identifiers of the created links whose API key and webhook secret the reader saved. */
    savedSecrets = $state<string[]>( [] );

    /**
     * Departure from the results the reader asked for while secrets shown once are not saved, held until they
     * choose in the leave dialog: running it leaves, dropping it stays.
     */
    pendingLeave = $state<( () => void ) | null>( null );

    /** Whether the addresses this tab kept were read, once a page load. */
    #isDraftRead = false;

    /** Next identifier given to a row. */
    #nextId = 1;

    /** Key of the submission, which a change of the options meanwhile leaves alone. */
    #keyPlan: KeyPlan = { isShared: false, heldKey: null };

    /** New key the links of the submission share, once the answer creating the first of them gave it. */
    #sharedKey: string | null = null;

    /**
     * Answers of the API about the custom slugs already checked, by slug, so typing a slug again asks nothing. An
     * answer may go stale when another link takes the slug meanwhile: the creation request has the last word.
     */
    readonly #slugAnswers = new Map<string, boolean>();

    /** Number of rows that still accept an address, within what the administrator lets one submission hold. */
    remaining = $derived( Math.max( 0, access.limits.batchSize - this.rows.length ) );

    /** Choice of the key narrowed to what applies (see `keyChoice`). */
    readonly #keyChoice = $derived.by( (): KeyChoice =>
    {
        if ( access.isAdmin )
        {
            return "each";
        }

        return this.options.keyChoice === "each" && this.rows.length < 2 ? "shared" : this.options.keyChoice;
    } );

    /**
     * Key that manages the links, among the choices that apply: the administrator API key takes the header of a
     * management key, so each link then gets its own, and a single link has no key to share.
     */
    get keyChoice(): KeyChoice
    {
        return this.#keyChoice;
    }

    /** Keeps the key the reader picked. */
    set keyChoice( choice: KeyChoice )
    {
        this.options.keyChoice = choice;
    }

    /** Number of links the key the reader holds can still take. */
    keyRoom = $derived( Math.max( 0, ( this.options.existingKey?.maxLinks ?? 0 ) - ( this.options.existingKey?.links ?? 0 ) ) );

    /** Problem of the key the reader holds: not recognized yet, or without room for every address. */
    keyProblem = $derived.by( (): "missing" | "full" | null =>
    {
        if ( !this.options.joinsExistingKey )
        {
            return null;
        }

        if ( this.options.existingKey === null )
        {
            return "missing";
        }

        return this.keyRoom < this.rows.length ? "full" : null;
    } );

    /** Whether the options can be sent: every enabled section is valid, and the key the links join takes them. */
    canSubmit = $derived( this.options.isValid && this.keyProblem === null );

    /** Rows whose address or slug the API would refuse. */
    invalidRows = $derived( this.rows.filter( ( row ) => this.rowProblem( row ) !== null ) );

    /** Whether the address step can lead to the options. */
    canContinue = $derived( this.rows.length > 0 && this.invalidRows.length === 0 );

    /** Whether every address of the last submission has its link. */
    hasCreatedAll = $derived( this.results.length > 0 && this.results.every( ( result ) => result.link !== null ) );

    /** Created links carrying an API key or a webhook secret, which the API shows only once. */
    linksWithSecrets = $derived( this.results.flatMap( ( result ) =>
    {
        const hasSecret = result.link?.options.apiKey || result.link?.options.webhook?.secret;

        return result.link && hasSecret ? [ result.link ] : [];
    } ) );

    /** Whether a secret of the results would be lost for good if the reader left now. */
    hasUnsavedSecrets = $derived( this.linksWithSecrets.some( ( link ) => !this.savedSecrets.includes( link.id ) ) );

    /** Whether the reader changed an option, which a page load would undo. */
    hasOptions = $derived( this.options.isChanged );

    /**
     * Addresses worth keeping if the page loads again: none once the links are created, and while they are being sent
     * those not sent yet, so none is created twice. The field above the list keeps its text in any case.
     */
    keptDraft = $derived.by( (): AddressDraft =>
    {
        const left = this.submitting ? this.rows.slice( this.results.length ) : this.rows;
        const rows = this.step === "results" ? [] : left.map( ( { url, slug } ) => ( { url, slug } ) );

        return { rows, text: this.draft };
    } );

    /**
     * Brings back the addresses this tab kept before the page loaded, and checks their custom slugs again. Only the
     * first call of a page load reads them. Call it in the browser only.
     */
    restoreDraft()
    {
        if ( this.#isDraftRead )
        {
            return;
        }

        const { rows, text } = readAddressDraft();

        this.#isDraftRead = true;
        this.draft = text;
        this.rows = rows.map( ( { url, slug } ) => ( { id: this.#nextId++, url, slug, takenSlug: null } ) );

        for ( const row of this.rows )
        {
            void this.checkSlug( row.id );
        }
    }

    /**
     * Problem of the address of a row, apart from its slug. The API refuses a short link of this site, since it would
     * lead back to itself.
     *
     * @param row Address row.
     */
    urlProblem( row: AddressRow ): RowProblem | null
    {
        return findAddressProblem( row.url, "" ) ?? ( isOwnShortUrl( row.url ) ? "self" : null );
    }

    /**
     * Problem of the custom slug of a row. A slug the API said is taken stays a problem until the reader changes it.
     *
     * @param row Address row.
     */
    slugProblem( row: AddressRow ): RowProblem | null
    {
        const slug = row.slug.trim();

        if ( slug === "" || isSlugAccepted( slug, access.slugLength ) )
        {
            return slug !== "" && row.takenSlug === slug ? "taken" : null;
        }

        return "slug";
    }

    /**
     * First problem of a row, its address before its slug.
     *
     * @param row Address row.
     */
    rowProblem( row: AddressRow ): RowProblem | null
    {
        return this.urlProblem( row ) ?? this.slugProblem( row );
    }

    /**
     * Asks the API whether the custom slug of a row is free, and marks it taken when another link holds it. An empty
     * slug, or one the API would refuse, is not sent: the row already says what is wrong with it. An answer that comes
     * back after the reader changed the slug is dropped, and a missing answer marks nothing, since the creation request
     * decides. A slug already checked reuses its answer without a request.
     *
     * @param id Identifier of the row.
     */
    async checkSlug( id: number ): Promise<void>
    {
        const slug = this.rows.find( ( row ) => row.id === id )?.slug.trim() ?? "";

        if ( !isSlugAccepted( slug, access.slugLength ) )
        {
            return;
        }

        const available = this.#slugAnswers.get( slug ) ?? await isSlugAvailable( slug );
        const row = this.rows.find( ( candidate ) => candidate.id === id );

        if ( available !== null )
        {
            this.#slugAnswers.set( slug, available );
        }

        if ( row?.slug.trim() === slug && available === false )
        {
            row.takenSlug = slug;
        }
    }

    /**
     * Adds the addresses of a text within the submission limit. Those left out stay in the field above the list.
     *
     * @param text Text holding one or several addresses.
     * @returns Number of addresses left out because the limit was reached.
     */
    addAddresses( text: string ): number
    {
        const addresses = splitAddresses( text );
        const accepted = addresses.slice( 0, this.remaining );

        for ( const url of accepted )
        {
            this.rows.push( { id: this.#nextId++, url, slug: "", takenSlug: null } );
        }

        if ( accepted.length > 0 )
        {
            this.removedRows = [];
        }

        this.draft = addresses.slice( accepted.length ).join( " " );

        return addresses.length - accepted.length;
    }

    /**
     * Starts a new list with the addresses of a text, in place of the list and the options this tab kept. A text
     * without an address leaves them as they are. While links are being sent, or while the results hold secrets the
     * reader has not saved, the addresses wait in the field above the list instead.
     *
     * @param text Text holding one or several addresses.
     */
    startWith( text: string )
    {
        const addresses = splitAddresses( text );

        if ( addresses.length === 0 )
        {
            return;
        }

        this.#isDraftRead = true;

        if ( this.submitting || this.hasUnsavedSecrets )
        {
            this.draft = addresses.join( " " );

            return;
        }

        this.reset();
        this.addAddresses( text );
    }

    /**
     * Finds the first row above holding the same address, which gets a second link of its own if the reader goes on.
     *
     * @param row Row of the list.
     * @returns Position of the other row from 1, or `null` when the address is the first of its kind.
     */
    findTwin( row: AddressRow ): number | null
    {
        const address = row.url.trim();
        const position = this.rows.findIndex( ( other ) => other.url.trim() === address );

        return address === "" || position === -1 || this.rows[ position ].id === row.id ? null : position + 1;
    }

    /**
     * Adds an empty row the reader fills in place.
     */
    addEmptyRow()
    {
        if ( this.remaining > 0 )
        {
            this.rows.push( { id: this.#nextId++, url: "", slug: "", takenSlug: null } );
            this.removedRows = [];
        }
    }

    /**
     * Removes one row, keeping it aside so the reader can bring it back.
     *
     * @param id Identifier of the row.
     */
    removeRow( id: number )
    {
        this.removedRows = this.rows.map( ( row, index ) => ( { row, index } ) ).filter( ( { row } ) => row.id === id );
        this.rows = this.rows.filter( ( row ) => row.id !== id );
    }

    /**
     * Removes every row, keeping them aside so the reader can bring them back.
     */
    clearRows()
    {
        this.removedRows = this.rows.map( ( row, index ) => ( { row, index } ) );
        this.rows = [];
        this.attempted = false;
    }

    /**
     * Brings back the rows removed last, each at its former place.
     */
    restoreRows()
    {
        const rows = [ ...this.rows ];

        for ( const { row, index } of this.removedRows )
        {
            rows.splice( index, 0, row );
        }

        this.rows = rows;
        this.removedRows = [];
    }

    /**
     * Goes to the options when every address is valid, otherwise reveals the problems.
     *
     * @returns Whether the step changed.
     */
    goToOptions(): boolean
    {
        this.attempted = true;

        if ( this.canContinue )
        {
            this.step = "options";
        }

        return this.canContinue;
    }

    /**
     * Sends one request per address, one after the other, then shows the results. A failed address
     * does not stop the others.
     */
    async submit()
    {
        this.submitting = true;
        this.pressedEarly = false;
        this.progress = 0;
        this.results = [];
        this.#sharedKey = null;
        this.#keyPlan = {
            isShared: this.options.apiManagement && this.keyChoice === "shared",
            heldKey: this.options.joinsExistingKey ? this.options.existingKey?.key ?? null : null
        };

        for ( const row of this.rows )
        {
            this.results.push( await this.#create( row ) );
            this.progress++;
        }

        this.submitting = false;
        this.step = "results";
    }

    /**
     * Sends one failed address again, with the address the reader may have corrected. When the key the reader holds was
     * refused, the address and the next ones sent again share a new key instead.
     *
     * @param index Position of the result to retry.
     */
    async retry( index: number )
    {
        if ( this.results[ index ].errorCode === "key" && this.#keyPlan.heldKey !== null )
        {
            this.#keyPlan = { isShared: true, heldKey: null };
        }

        this.submitting = true;
        this.retrying = index;
        this.results[ index ] = await this.#create( this.results[ index ].row );
        this.retrying = null;
        this.submitting = false;
    }

    /**
     * Marks the secrets of the results as saved, once the reader downloaded them or said they kept them.
     */
    markSecretsSaved()
    {
        this.savedSecrets = this.linksWithSecrets.map( ( link ) => link.id );
    }

    /**
     * Leaves the results now, or, while secrets shown once are not saved, holds the departure for the reader to
     * confirm in the leave dialog.
     *
     * @param leave Departure the reader asked for.
     */
    requestLeave( leave: () => void )
    {
        if ( this.hasUnsavedSecrets )
        {
            this.pendingLeave = leave;

            return;
        }

        leave();
    }

    /**
     * Starts a new submission from an empty form. The field keeps the addresses the last one had no room for.
     */
    reset()
    {
        this.rows = [];
        this.removedRows = [];
        this.results = [];
        this.savedSecrets = [];
        this.#sharedKey = null;
        this.pendingLeave = null;
        this.attempted = false;
        this.asksConsent = false;
        this.pressedEarly = false;
        this.options = new LinkOptions();
        this.step = "addresses";
    }

    /**
     * Creates the link of one row.
     * The key the reader unlocked the options with goes with the request, and skips the anti-robot check when it lifts
     * it. So does the management key the link joins: the one the reader holds, or the one the first link of a shared
     * key got. When the API refuses that shared key, at its cap or gone with a link deleted meanwhile, the link gets a
     * new key, which the next ones share. When it refuses the key the reader holds, the row says so and offers a new
     * one.
     *
     * @param row Address and optional slug.
     */
    async #create( row: AddressRow ): Promise<LinkResult>
    {
        const { isShared, heldKey } = this.#keyPlan;
        const failure = {
            row,
            link: null,
            apiKey: null,
            joined: false,
            error: null,
            errorCode: null,
            isSelfReference: false,
            isSuspected: false
        };
        const joinedKey = heldKey ?? ( isShared ? this.#sharedKey : null );
        const captcha = await solveCaptcha( access.captchaEnabled && !access.skipsCaptcha );

        if ( captcha === null )
        {
            return { ...failure, errorCode: "captcha" };
        }

        const slug = row.slug.trim();
        const input: LinkInput = { url: row.url.trim(), options: this.options.toInput( joinedKey !== null ) };

        if ( slug !== "" )
        {
            input.slug = slug;
        }

        if ( captcha !== undefined )
        {
            input.captcha = captcha;
        }

        const keyHeader: Record<string, string> = joinedKey === null ? {} : { Authorization: `Bearer ${ joinedKey }` };
        const result = await createLink( input, { ...access.headers(), ...keyHeader } );

        if ( result.ok )
        {
            const apiKey = result.link.options.apiKey ?? ( heldKey === null ? joinedKey : null );

            this.#sharedKey = isShared ? apiKey : null;

            return { ...failure, link: result.link, apiKey, joined: heldKey !== null };
        }

        if ( result.error === "network" )
        {
            return { ...failure, errorCode: "network" };
        }

        if ( joinedKey !== null && KEY_REFUSALS.includes( result.status ) )
        {
            if ( heldKey !== null )
            {
                return { ...failure, errorCode: "key" };
            }

            this.#sharedKey = null;

            return this.#create( row );
        }

        return {
            ...failure,
            error: Shortener.#describe( result.error ),
            isSelfReference: result.status === SELF_REFERENCE_STATUS,
            isSuspected: isSuspectedUrl( result.error )
        };
    }

    /**
     * Picks the most precise translated message of an error body: the first violation when there is one.
     *
     * @param error Error body of the API.
     */
    static #describe( error: ApiError ): string
    {
        const violations = Object.values( error.errors ?? {} ).flat();

        return violations[ 0 ]?.message ?? error.message;
    }
}

/**
 * Shared state of the shortening flow.
 *
 * @author Claude
 */
export const shortener = new Shortener();
