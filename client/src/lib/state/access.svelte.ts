import { SLUG_LENGTH } from "#lib/utils/url.js";
import { server } from "./api-server.svelte.js";
import { EXPIRATION_DAYS_MAX } from "#lib/utils/expiration.js";
import { DEFAULT_PRIVACY, EMPTY_LEGAL_FACTS } from "#lib/config/legal.js";
import { getInstance, identifyKey, keyHeaders, type KeyIdentity } from "#lib/api/instance.js";
import type {
    Instance,
    LegalSettings,
    InstanceLimits,
    PrivacySettings,
    AnalyticsSettings
} from "#lib/api/types.js";

/**
 * Features of an instance that never answered: every one open, since the API refuses a closed one anyway and the
 * reader then reads its message.
 *
 * @author Claude
 */
const OPEN_FEATURES: Instance[ "features" ] = { linkCreation: true, webhooks: true, mqtt: true, mcp: true, expiration: true };

/**
 * Rules of an instance that never answered, those of a new one: the API checks them again anyway.
 *
 * @author Claude
 */
const DEFAULT_LIMITS: InstanceLimits = {
    batchSize: 10,
    slugMinLength: SLUG_LENGTH.min,
    slugMaxLength: SLUG_LENGTH.max,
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
};

/**
 * Capability of an access key that lifts the anti-robot check.
 *
 * @author Claude
 */
const CAPTCHA_BYPASS = "captcha_bypass";

/**
 * What the reader may do on this instance: whether it is set up, the features the administrator keeps open, the rules
 * and the public settings the website follows (the version, the anti-robot check and the analytics), and the key
 * applied in the summary of the shortener options, which the API recognized as the administrator API key or an access
 * key. The administrator goes through every closed feature and the anti-robot check; an access key only lifts what its
 * capabilities say. The key lives in this object alone, never in the storage of the browser nor in the address, so
 * reloading the page forgets it.
 *
 * @author Claude
 */
class Access
{
    /** Whether the instance is set up, `null` until the API answers. */
    initialized = $state<boolean | null>( null );

    /** Whether the last reading of the instance got no usable answer from the API. */
    unavailable = $state( false );

    /** Whether the reader asked for another reading, which the notice of the failure waits for. */
    retrying = $state( false );

    /**
     * Whether the page says that the server of the site does not answer. A server the reader chose has its own banner.
     */
    isDown = $derived( server.isOwn && ( this.unavailable || this.retrying ) );

    /** Features of the instance, all open until the API says otherwise. */
    features = $state<Instance[ "features" ]>( { ...OPEN_FEATURES } );

    /** Rules the website follows, those of a new instance until the API answers. */
    limits = $state<InstanceLimits>( { ...DEFAULT_LIMITS } );

    /** Version of the API, empty until it answers. */
    version = $state( "" );

    /** Whether creating and reporting a link need the anti-robot check, off until the API says otherwise. */
    captchaEnabled = $state( false );

    /** Analytics the website loads, `null` until the API answers, and for any server but the one of the site. */
    analytics = $state<AnalyticsSettings | null>( null );

    /** Facts of the legal documents, `null` until the API answers, and for any server but the one of the site. */
    legal = $state<LegalSettings | null>( null );

    /** What the site declares of the personal data, `null` until the API answers, and for any server but its own. */
    privacy = $state<PrivacySettings | null>( null );

    /** Key the API recognized, empty without one. */
    key = $state( "" );

    /** Kind of the key, or `null` without one. */
    identity = $state<KeyIdentity | null>( null );

    /** Whether the key is the administrator API key. */
    isAdmin = $derived( this.identity?.kind === "admin" );

    /** Whether the reader may create links. */
    canCreate = $derived( this.features.linkCreation || this.isAdmin );

    /** Whether the reader may give their links a webhook. */
    canUseWebhooks = $derived( this.features.webhooks || this.isAdmin );

    /** Whether the reader may give their links an MQTT broker. */
    canUseMqtt = $derived( this.features.mqtt || this.isAdmin );

    /** Whether the reader may give their links an expiration date. */
    canUseExpiration = $derived( this.features.expiration || this.isAdmin );

    /** Longest life the reader may give a link, in days: the administrator is exempt from the one they set. */
    expirationDays = $derived( this.isAdmin ? EXPIRATION_DAYS_MAX : this.limits.expirationDays );

    /** Lengths of the custom slugs the reader may choose: the administrator is exempt from those they set. */
    slugLength = $derived( this.isAdmin ? SLUG_LENGTH : { min: this.limits.slugMinLength, max: this.limits.slugMaxLength } );

    /** Capabilities of the access key, empty without one or with the administrator API key. */
    capabilities = $derived( this.identity?.kind === "access" ? this.identity.capabilities : [] );

    /** Whether the creation needs no anti-robot check. */
    skipsCaptcha = $derived( this.isAdmin || this.capabilities.includes( CAPTCHA_BYPASS ) );

    /** Reading of the instance under way or done, shared by the components that need it. */
    #loading: Promise<void> | null = null;

    /**
     * Reads whether the instance is set up, its features and its public settings, once a visit: every page shares the
     * same answer. Call it from `onMount` only; a failure keeps every feature open, leaves `initialized` unknown and
     * sets `unavailable` until the next attempt.
     */
    load(): Promise<void>
    {
        this.#loading ??= this.#read();

        return this.#loading;
    }

    /**
     * Reads the instance again after a failure, the notice staying in place meanwhile.
     *
     * @returns Whether the API answered.
     */
    async retry(): Promise<boolean>
    {
        this.retrying = true;
        await this.load();
        this.retrying = false;

        return !this.unavailable;
    }

    /**
     * Asks the API for the instance; a failure lets the next `load()` ask again.
     */
    async #read(): Promise<void>
    {
        this.unavailable = false;

        const result = await getInstance( this.identity === null ? {} : this.headers() );

        if ( !result.ok )
        {
            this.#loading = null;
            this.unavailable = true;

            return;
        }

        this.apply( result.data );
    }

    /**
     * Keeps what an answer of the API says of the instance. The analytics of another server are dropped: they name a
     * script to load, which would run on this site with the management keys it remembers within reach, and anyone can
     * write a short link that names a server of their own. Its legal facts and its privacy are dropped too: they are not
     * those of this site.
     *
     * @param instance Instance as the API answered it.
     */
    apply( instance: Omit<Instance, "caller"> )
    {
        this.initialized = instance.initialized;
        this.version = instance.version;
        this.features = { ...OPEN_FEATURES, ...instance.features };
        this.limits = { ...DEFAULT_LIMITS, ...instance.limits };
        this.captchaEnabled = instance.captcha.enabled;
        this.analytics = server.isOwn ? instance.analytics : null;
        this.legal = server.isOwn ? { ...EMPTY_LEGAL_FACTS, ...instance.legal } : null;
        this.privacy = server.isOwn ? { ...DEFAULT_PRIVACY, ...instance.privacy } : null;
    }

    /**
     * Headers sending the key with a request, empty without one.
     */
    headers(): Record<string, string>
    {
        return this.identity === null ? {} : keyHeaders( this.identity, this.key );
    }

    /**
     * Has the API recognize a key, and keeps it when it does.
     *
     * @param key Key the reader typed.
     * @returns `null` once the key is kept, or the reason of the refusal.
     */
    async unlock( key: string ): Promise<"invalid" | "network" | null>
    {
        const result = await identifyKey( key.trim() );

        if ( !result.ok )
        {
            return result.error;
        }

        this.key = key.trim();
        this.identity = result.identity;
        this.apply( result.instance );

        return null;
    }

    /**
     * Forgets the key.
     */
    forget()
    {
        this.key = "";
        this.identity = null;
    }
}

/**
 * What the reader may do on this instance, shared by the shortener.
 *
 * @author Claude
 */
export const access = new Access();
