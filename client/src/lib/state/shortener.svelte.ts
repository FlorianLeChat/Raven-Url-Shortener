import { access } from "./access.svelte.js";
import { isLinkIdentifier } from "../../params.js";
import { solveCaptcha } from "#lib/api/captcha.js";
import { createLink, isSlugAvailable } from "#lib/api/links.js";
import { MAX_ADDRESSES, PASSWORD_BYTES, MAX_VISITS_RANGE } from "#lib/config/shortener.js";
import { findAddressProblem, splitAddresses, type AddressProblem } from "#lib/utils/url.js";
import type { Link, ApiError, LinkEvent, LinkInput, MaxVisitsAction, LinkOptionsInput } from "#lib/api/types.js";

const HTTPS_PATTERN = /^https:\/\/\S+$/i;
const MQTTS_PATTERN = /^mqtts:\/\/\S+$/i;
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+$/;
const DAY_IN_MS = 86_400_000;

/**
 * Status of the API refusing an address that leads back to the shortener itself ("I'm a teapot").
 *
 * @author Claude
 */
const SELF_REFERENCE_STATUS = 418;

/**
 * Date a number of days from now.
 *
 * @param days Days to add.
 * @author Claude
 */
const daysFromNow = ( days: number ): Date => new Date( Date.now() + days * DAY_IN_MS );

/**
 * Turns the local value of a `datetime-local` field into the ISO 8601 instant the API expects.
 *
 * @param value Local date and time, as `YYYY-MM-DDTHH:mm`.
 * @author Claude
 */
const toIsoDate = ( value: string ): string => new Date( value ).toISOString();

/**
 * Writes a date as the local `YYYY-MM-DDTHH:mm` value a `datetime-local` field expects.
 *
 * @param date Date to write.
 * @author Claude
 */
const toDateTimeInput = ( date: Date ): string =>
{
    const pad = ( value: number ) => String( value ).padStart( 2, "0" );
    const day = `${ date.getFullYear() }-${ pad( date.getMonth() + 1 ) }-${ pad( date.getDate() ) }`;

    return `${ day }T${ pad( date.getHours() ) }:${ pad( date.getMinutes() ) }`;
};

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
 * Problem of an address row: one the API would refuse without a request, or a custom slug another link holds.
 *
 * @author Claude
 */
type RowProblem = AddressProblem | "taken";

/**
 * Outcome of one address after the submission. A failure keeps the translated message of the API,
 * or a machine-readable code (`network`, `captcha`) the component maps to a message. `isSelfReference` marks an
 * address the API refused for leading back to the shortener itself, which the results show apart.
 *
 * @author Claude
 */
export type LinkResult = {
    row: AddressRow;
    link: Link | null;
    error: string | null;
    errorCode: "network" | "captcha" | null;
    isSelfReference: boolean;
};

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

    /** Whether each link gets an API key. */
    apiManagement = $state( false );

    /** Address reminded before the API keys expire, once confirmed; empty for no reminder. */
    reminderEmail = $state( "" );

    /** Whether the events go to a webhook. */
    webhookEnabled = $state( false );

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

    /** Problem of the expiration section: the API accepts a date between tomorrow and one year from now. */
    expirationProblem = $derived.by( (): "missing" | "range" | null =>
    {
        if ( !this.expirationEnabled )
        {
            return null;
        }

        if ( this.expiresAt === "" )
        {
            return "missing";
        }

        const time = Date.parse( this.expiresAt );
        const isInRange = time >= daysFromNow( 1 ).getTime() && time <= daysFromNow( 365 ).getTime();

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
    reminderProblem = $derived( this.reminderActive && !EMAIL_PATTERN.test( this.reminderEmail.trim() ) ? "email" : null );

    /** Problem of the webhook section: only an HTTPS address is accepted. */
    webhookProblem = $derived( this.webhookActive && !HTTPS_PATTERN.test( this.webhookUrl.trim() ) ? "https" : null );

    /** Problem of the MQTT section: a `mqtts://` address and a topic are both required. */
    mqttProblem = $derived.by( (): "url" | "topic" | null =>
    {
        if ( !this.mqttActive )
        {
            return null;
        }

        if ( !MQTTS_PATTERN.test( this.mqttUrl.trim() ) )
        {
            return "url";
        }

        return this.mqttTopic.trim() === "" ? "topic" : null;
    } );

    /** Earliest expiration date the API accepts, as a `datetime-local` value. */
    get expirationMin(): string
    {
        return toDateTimeInput( daysFromNow( 1 ) );
    }

    /** Latest expiration date the API accepts, as a `datetime-local` value. */
    get expirationMax(): string
    {
        return toDateTimeInput( daysFromNow( 365 ) );
    }

    /** Whether the reminder address is sent: it needs the link management. */
    get reminderActive(): boolean
    {
        return this.apiManagement && this.reminderEmail.trim() !== "";
    }

    /** Whether the webhook is sent: it needs the link management. */
    get webhookActive(): boolean
    {
        return this.apiManagement && this.webhookEnabled;
    }

    /** Whether the MQTT broker is sent: it needs the link management. */
    get mqttActive(): boolean
    {
        return this.apiManagement && this.mqttEnabled;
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
        const date = daysFromNow( days );

        date.setHours( date.getHours() + 1, 0, 0, 0 );

        this.expirationEnabled = true;
        this.expiresAt = toDateTimeInput( date );
    }

    /**
     * Builds the `options` object of the request from the enabled sections only.
     *
     * @returns The options, or `undefined` when none is enabled.
     */
    toInput(): LinkOptionsInput | undefined
    {
        const input: LinkOptionsInput = {};

        if ( this.passwordEnabled )
        {
            input.password = this.password;
        }

        if ( this.expirationEnabled && this.expiresAt !== "" )
        {
            input.expiresAt = toIsoDate( this.expiresAt );
        }

        if ( this.maxVisitsEnabled )
        {
            input.maxVisits = this.maxVisits;
            input.maxVisitsAction = this.maxVisitsAction;
        }

        if ( this.apiManagement )
        {
            input.apiManagement = true;
        }

        if ( this.reminderActive )
        {
            input.reminderEmail = this.reminderEmail.trim();
        }

        if ( this.webhookActive )
        {
            input.webhookUrl = this.webhookUrl.trim();
            input.webhookEvents = this.webhookEvents;
        }

        if ( this.mqttActive )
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

    /** Rows removed by the last "Clear all", kept until the reader adds an address, so the clearing can be undone. */
    clearedRows = $state<AddressRow[]>( [] );

    /** Identifiers of the created links whose API key and webhook secret the reader downloaded. */
    savedSecrets = $state<string[]>( [] );

    /**
     * Departure from the results the reader asked for while secrets shown once are not saved, held until they
     * choose in the leave dialog: running it leaves, dropping it stays.
     */
    pendingLeave = $state<( () => void ) | null>( null );

    /** Next identifier given to a row. */
    #nextId = 1;

    /**
     * Answers of the API about the custom slugs already checked, by slug, so typing a slug again asks nothing. An
     * answer may go stale when another link takes the slug meanwhile: the creation request has the last word.
     */
    readonly #slugAnswers = new Map<string, boolean>();

    /** Number of rows that still accept an address. */
    remaining = $derived( MAX_ADDRESSES - this.rows.length );

    /** Rows whose address or slug the API would refuse. */
    invalidRows = $derived( this.rows.filter( ( row ) => this.rowProblem( row ) !== null ) );

    /** Whether the address step can lead to the options. */
    canContinue = $derived( this.rows.length > 0 && this.invalidRows.length === 0 );

    /** Created links carrying an API key or a webhook secret, which the API shows only once. */
    linksWithSecrets = $derived( this.results.flatMap( ( result ) =>
    {
        const hasSecret = result.link?.options.apiKey || result.link?.options.webhook?.secret;

        return result.link && hasSecret ? [ result.link ] : [];
    } ) );

    /** Whether a secret of the results would be lost for good if the reader left now. */
    hasUnsavedSecrets = $derived( this.linksWithSecrets.some( ( link ) => !this.savedSecrets.includes( link.id ) ) );

    /**
     * First problem of a row. A slug the API said is taken stays a problem until the reader changes it.
     *
     * @param row Address row.
     */
    rowProblem( row: AddressRow ): RowProblem | null
    {
        const isSlugTaken = row.takenSlug !== null && row.takenSlug === row.slug.trim();

        return findAddressProblem( row.url, row.slug ) ?? ( isSlugTaken ? "taken" : null );
    }

    /**
     * Asks the API whether the custom slug of a row is free, and marks it taken when another link holds it. An empty
     * or malformed slug is not sent: the row already says what is wrong with it. An answer that comes back after the
     * reader changed the slug is dropped, and a missing answer marks nothing, since the creation request decides. A
     * slug already checked reuses its answer without a request.
     *
     * @param id Identifier of the row.
     */
    async checkSlug( id: number ): Promise<void>
    {
        const slug = this.rows.find( ( row ) => row.id === id )?.slug.trim() ?? "";

        if ( !isLinkIdentifier( slug ) )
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
     * Adds the addresses of a pasted text, one per line, within the submission limit.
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
            this.clearedRows = [];
        }

        return addresses.length - accepted.length;
    }

    /**
     * Adds an empty row the reader fills in place.
     */
    addEmptyRow()
    {
        if ( this.remaining > 0 )
        {
            this.rows.push( { id: this.#nextId++, url: "", slug: "", takenSlug: null } );
            this.clearedRows = [];
        }
    }

    /**
     * Removes one row.
     *
     * @param id Identifier of the row.
     */
    removeRow( id: number )
    {
        this.rows = this.rows.filter( ( row ) => row.id !== id );
    }

    /**
     * Removes every row, keeping them aside so the reader can bring them back.
     */
    clearRows()
    {
        this.clearedRows = this.rows;
        this.rows = [];
        this.attempted = false;
    }

    /**
     * Brings back the rows the last "Clear all" removed.
     */
    restoreRows()
    {
        this.rows = this.clearedRows;
        this.clearedRows = [];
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
        this.progress = 0;
        this.results = [];

        for ( const row of this.rows )
        {
            this.results.push( await this.#create( row ) );
            this.progress++;
        }

        this.submitting = false;
        this.step = "results";
    }

    /**
     * Sends one failed address again, with the address the reader may have corrected.
     *
     * @param index Position of the result to retry.
     */
    async retry( index: number )
    {
        this.submitting = true;
        this.results[ index ] = await this.#create( this.results[ index ].row );
        this.submitting = false;
    }

    /**
     * Marks the secrets of the results as saved once the reader downloaded them.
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
     * Starts a new submission from an empty form.
     */
    reset()
    {
        this.rows = [];
        this.clearedRows = [];
        this.results = [];
        this.savedSecrets = [];
        this.pendingLeave = null;
        this.attempted = false;
        this.options = new LinkOptions();
        this.step = "addresses";
    }

    /**
     * Creates the link of one row.
     * The key the reader unlocked the options with goes with the request, and skips the anti-robot check when it lifts
     * it.
     *
     * @param row Address and optional slug.
     */
    async #create( row: AddressRow ): Promise<LinkResult>
    {
        const captcha = await solveCaptcha( access.captchaEnabled && !access.skipsCaptcha );

        if ( captcha === null )
        {
            return { row, link: null, error: null, errorCode: "captcha", isSelfReference: false };
        }

        const slug = row.slug.trim();
        const input: LinkInput = { url: row.url.trim(), options: this.options.toInput() };

        if ( slug !== "" )
        {
            input.slug = slug;
        }

        if ( captcha !== undefined )
        {
            input.captcha = captcha;
        }

        const result = await createLink( input, access.headers() );

        if ( result.ok )
        {
            return { row, link: result.link, error: null, errorCode: null, isSelfReference: false };
        }

        if ( result.error === "network" )
        {
            return { row, link: null, error: null, errorCode: "network", isSelfReference: false };
        }

        return {
            row,
            link: null,
            error: Shortener.#describe( result.error ),
            errorCode: null,
            isSelfReference: result.status === SELF_REFERENCE_STATUS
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
