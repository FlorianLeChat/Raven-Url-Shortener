import type { ManageEntry } from "#lib/utils/history.js";
import { remembered } from "#lib/state/remembered.svelte.js";
import type {
    Link,
    Page,
    LinkPage,
    LinkSort,
    AccessKey,
    LinkEvent,
    LinkField,
    LinkReport,
    ReviewItem,
    ManagedLink,
    TrustRequest,
    WebhookFormat,
    LinkStateFilter,
    InstanceSettingsInput
} from "#lib/api/types.js";

/**
 * Who opens the management page: the creator of a link, with its API key, or the administrator of the instance,
 * with the administrator API key, who can open any link.
 *
 * @author Claude
 */
export type ManagerRole = "owner" | "admin";

/**
 * Tab of the administrator's screen: the search of the links, the reports and trust requests to review, the statistics
 * of the instance, its settings or its keys.
 *
 * @author Claude
 */
export type AdminTab = "links" | "reviews" | "instance" | "settings" | "keys";

/**
 * Tab of a managed link: its overview and trust, its settings and actions, the links of its key, or its statistics.
 *
 * @author Claude
 */
export type LinkTab = "overview" | "settings" | "key" | "statistics";

/**
 * Tabs an address may name, those of the administrator's screen, then those of a link.
 *
 * @author Claude
 */
const ADMIN_TABS: AdminTab[] = [ "links", "reviews", "instance", "settings", "keys" ];
const LINK_TABS: LinkTab[] = [ "overview", "settings", "key", "statistics" ];

/**
 * Start of the identifier of a section of the settings, which its name in the address leaves out.
 *
 * @author Claude
 */
const SECTION_PREFIX = "settings-";

/**
 * API key the API issued during the session, with what it was issued for: a rotation replaces the key of every link
 * that shares it, a detachment gives the link a key of its own, and the administrator creates access keys. A `webhook`
 * is no key but the secret that signs the requests of a new webhook, shown once in the same way. `name` is the slug of
 * the link, or the holder of an access key, whose `id` is kept so a new name follows.
 *
 * @author Claude
 */
export type IssuedKey = { kind: "rotated" | "detached" | "access" | "webhook"; name: string; key: string; id?: string };

/**
 * Pages in view of the reports and of the trust requests waiting for a review.
 *
 * @author Claude
 */
export type ReviewPages = { reports: Page<LinkReport>; trustRequests: Page<TrustRequest> };

/**
 * Value typed in a setting of a link and not saved yet.
 *
 * @author Claude
 */
type LinkDraft = { linkId: string; field: LinkField; value: string | number };

/**
 * Webhook or MQTT broker of a key being edited: the fields of both, the events empty for all of them, and the values it
 * started from, written as text to tell whether something changed.
 *
 * @author Claude
 */
export type DestinationDraft = {
    linkId: string;
    kind: "webhook" | "mqtt";
    isNew: boolean;
    values: { url: string; topic: string; format: WebhookFormat; events: LinkEvent[]; username: string; password: string };
    saved: string;
};

/**
 * Session of the management page: the key the reader typed, the search of the administrator and the link opened.
 * The key lives in this object alone, never in the storage of the browser nor in the address: it stays while the reader
 * visits the other pages of the site, and goes away with the document or once they sign out.
 *
 * @author Claude
 */
class Manager
{
    /** Who signed in, or `null` before the key is typed. */
    role = $state<ManagerRole | null>( null );

    /** API key of the link or administrator API key, sent with every request. */
    key = $state( "" );

    /** Last search of the administrator, kept while they open a link and come back. */
    query = $state( "" );

    /** State the last search is narrowed to, empty for every link. */
    stateFilter = $state<LinkStateFilter>( "" );

    /** Order of the last search, empty for the most recent first. */
    sort = $state<LinkSort>( "" );

    /** Reports and trust requests waiting for a review, a page of each, or `null` until they are read. */
    reviews = $state<ReviewPages | null>( null );

    /** Number of the latest change of the queue: the answer to a reading started before it is out of date. */
    reviewsRevision = 0;

    /** Tab the administrator chose last, kept while they open a link and come back. */
    adminTab = $state<AdminTab>( "links" );

    /** Tab of a managed link chosen last, kept while the reader opens another link. */
    linkTab = $state<LinkTab>( "overview" );

    /** Page of links the last search of the administrator answered. */
    results = $state<LinkPage | null>( null );

    /** Link being managed, or `null` while the administrator searches for one. */
    link = $state<ManagedLink | null>( null );

    /** API keys issued during the session, shown once: they stay in view until the reader saved them. */
    issuedKeys = $state<IssuedKey[]>( [] );

    /** Departure held by the leave dialog until the reader confirms it, or `null`. */
    pendingLeave = $state<( () => void ) | null>( null );

    /** Links opened from the list of a key, so the page starts again on each one. */
    opened = $state( 0 );

    /** Identifier of the section of the settings in view, or `null` on the first one. */
    settingsSection = $state<string | null>( null );

    /**
     * Settings of the instance being edited, kept while the administrator goes to another tab, and the saved ones they
     * started from, written as text to tell whether something changed.
     */
    settingsDraft = $state<{ input: InstanceSettingsInput; saved: string } | null>( null );

    /**
     * Values typed in the settings of the links and not saved yet, kept while the reader goes to another tab or to
     * another link. Like the key, they live in this object alone.
     */
    linkDrafts = $state<LinkDraft[]>( [] );

    /** Webhook or MQTT broker being edited, kept while the reader goes to another tab, or `null`. */
    destinationDraft = $state<DestinationDraft | null>( null );

    /** Whether the destination being edited holds changes the reader did not save. */
    hasDestinationChanges = $derived(
        this.destinationDraft !== null && JSON.stringify( this.destinationDraft.values ) !== this.destinationDraft.saved
    );

    /** Whether the settings of the instance hold changes the administrator did not save. */
    hasSettingsChanges = $derived(
        this.settingsDraft !== null && JSON.stringify( this.settingsDraft.input ) !== this.settingsDraft.saved
    );

    /** Whether the "Settings" tab of the open link holds a field not saved yet. */
    hasFieldChanges = $derived( this.linkDrafts.some( ( { field, linkId } ) => field !== "reminderEmail" && linkId === this.link?.id ) );

    /** Whether the "Key" tab of the open link holds a reminder address, a webhook or a broker not saved yet. */
    hasKeyChanges = $derived( this.hasDestinationChanges
        || this.linkDrafts.some( ( { field, linkId } ) => field === "reminderEmail" && linkId === this.link?.id ) );

    /** Whether something typed in the settings, of a link or of the instance, would be lost by leaving the page. */
    hasUnsavedChanges = $derived( this.hasSettingsChanges || this.hasDestinationChanges || this.linkDrafts.length > 0 );

    /** Slug of the link deleted last, so the page can say which link is gone. */
    deletedSlug = $state<string | null>( null );

    /**
     * Search of the administrator, as the entry of the history that shows it.
     *
     * @author Claude
     */
    get searchEntry(): ManageEntry
    {
        return { query: this.query, state: this.stateFilter, sort: this.sort, page: this.results?.page ?? 1, link: false };
    }

    /**
     * Tab in view, as the address of the page names it: none for the first tab of a screen.
     *
     * @author Claude
     */
    get addressTab(): string | null
    {
        const tab = this.link === null ? this.adminTab : this.linkTab;

        return tab === "links" || tab === "overview" ? null : tab;
    }

    /**
     * Section of the settings in view, as the address of the page names it: none outside the settings, nor on their
     * first section.
     *
     * @author Claude
     */
    get addressSection(): string | null
    {
        const isOnSettings = this.link === null && this.adminTab === "settings";
        const isFirst = this.settingsSection === null || this.settingsSection === `${ SECTION_PREFIX }features`;

        return isOnSettings && !isFirst ? this.settingsSection?.slice( SECTION_PREFIX.length ) ?? null : null;
    }

    /**
     * Opens the page on the tab an address names, a tab of a link when it names a link too.
     *
     * @param tab Tab read in the address, or `null`.
     * @param isLink Whether the address names a link.
     * @param section Section of the settings read in the address, or `null`; the form ignores one it does not know.
     * @author Claude
     */
    adoptTab( tab: string | null, isLink: boolean, section: string | null )
    {
        this.settingsSection = section === null ? null : `${ SECTION_PREFIX }${ section }`;

        if ( isLink )
        {
            this.linkTab = LINK_TABS.find( ( candidate ) => candidate === tab ) ?? "overview";

            return;
        }

        this.adminTab = ADMIN_TABS.find( ( candidate ) => candidate === tab ) ?? "links";
    }

    /**
     * Finds the key in view that manages a link: the creator signs with it, while the administrator, who does not hold
     * it, knows it by the slug it was issued for.
     *
     * @param link Link being managed.
     * @author Claude
     */
    issuedKeyOf( link: Link ): IssuedKey | undefined
    {
        return this.issuedKeys.find( ( { kind, name, key } ) =>
        {
            const isManagementKey = kind === "rotated" || kind === "detached";

            return this.role === "owner" ? key === this.key : isManagementKey && name === link.slug;
        } );
    }

    /**
     * Finds what the reader typed in a setting of the open link and did not save.
     *
     * @param field Field of the link.
     * @returns The value typed, or `undefined` when the field still shows the saved one.
     * @author Claude
     */
    draftOf( field: LinkField ): string | number | undefined
    {
        return this.linkDrafts.find( ( draft ) => draft.linkId === this.link?.id && draft.field === field )?.value;
    }

    /**
     * Keeps what the reader typed in a setting of the open link, or drops it once it is back to the saved value.
     *
     * @param field Field of the link.
     * @param value Value typed.
     * @param saved Value the API holds.
     * @author Claude
     */
    draftLink( field: LinkField, value: string | number, saved: string )
    {
        const linkId = this.link?.id;

        if ( linkId === undefined )
        {
            return;
        }

        const others = this.linkDrafts.filter( ( draft ) => draft.linkId !== linkId || draft.field !== field );

        this.linkDrafts = String( value ) === saved ? others : [ ...others, { linkId, field, value } ];
    }

    /**
     * Opens the management of a link, once the API accepted the key for it.
     *
     * @param role Who signed in.
     * @param key Key the API accepted.
     * @param link Link answered by the API.
     * @author Claude
     */
    open( role: ManagerRole, key: string, link: ManagedLink | null )
    {
        this.role = role;
        this.key = key;
        this.link = link;
        this.deletedSlug = null;
    }

    /**
     * Opens another link of the same key, on its overview.
     *
     * @param link Link answered by the API.
     * @author Claude
     */
    openSibling( link: ManagedLink )
    {
        this.link = link;
        this.linkTab = "overview";
        this.opened += 1;
    }

    /**
     * Replaces the link with the answer of a change, which carries no trust request: the latest one is kept. A
     * rotation answers the new key, which the creator signs with from now on, in place of the one it replaces. The
     * links remembered on this device follow their new slug, UUID or key, and the keys in view the new slug.
     *
     * @param link Link answered by the API.
     * @author Claude
     */
    update( link: Link )
    {
        const issuedKey = link.options.apiKey;
        const previousId = this.link?.id ?? link.id;
        const previousSlug = this.link?.slug ?? link.slug;

        this.linkDrafts = this.linkDrafts.map( ( draft ) =>
            ( draft.linkId === previousId ? { ...draft, linkId: link.id } : draft ) );

        this.link = { ...link, trustRequest: this.link?.trustRequest ?? null };

        if ( this.destinationDraft?.linkId === previousId )
        {
            this.destinationDraft.linkId = link.id;
        }

        this.issuedKeys = this.issuedKeys.map( ( issued ) =>
            ( issued.kind !== "access" && issued.name === previousSlug ? { ...issued, name: link.slug } : issued ) );

        this.#showWebhookSecret( link );
        remembered.follow( previousId, link, null );

        if ( issuedKey === null )
        {
            return;
        }

        const replaced = this.issuedKeyOf( link );
        const others = this.issuedKeys.filter( ( issued ) => issued !== replaced );

        this.issuedKeys = [ ...others, { kind: "rotated", name: link.slug, key: issuedKey } ];

        remembered.followRotation( link.id, issuedKey );

        if ( this.role === "owner" )
        {
            remembered.replaceKey( this.key, issuedKey );
            this.key = issuedKey;
        }
    }

    /**
     * Shows the key of a link just detached. When it is the link being managed, the creator signs with this key from
     * now on; the shared key still manages the other links.
     *
     * @param link Link answered by the API, with its new key.
     * @author Claude
     */
    detach( link: Link )
    {
        const key = link.options.apiKey ?? "";

        this.issuedKeys = [ ...this.issuedKeys, { kind: "detached", name: link.slug, key } ];

        remembered.follow( link.id, link, key );

        if ( this.link?.id === link.id )
        {
            this.link = { ...link, trustRequest: this.link.trustRequest };
            this.key = this.role === "owner" ? key : this.key;
        }
    }

    /**
     * Shows the value of an access key just created, which the API answers this once.
     *
     * @param accessKey Key answered by the API.
     * @author Claude
     */
    addAccessKey( { id, name, key }: AccessKey )
    {
        this.issuedKeys = [ ...this.issuedKeys, { kind: "access", name, key: key ?? "", id } ];
    }

    /**
     * Follows the new name of an access key whose value is still in view.
     *
     * @param accessKey Key answered by the API.
     * @author Claude
     */
    renameAccessKey( { id, name }: AccessKey )
    {
        this.issuedKeys = this.issuedKeys.map( ( issued ) => ( issued.id === id ? { ...issued, name } : issued ) );
    }

    /**
     * Follows a link just attached to the key of the session: a key issued during the session that it left empty no
     * longer exists, so it is no longer shown.
     *
     * @param link Link answered by the API.
     * @param formerKey API key the link left.
     * @param isFormerDeleted Whether the link was the last one of that key.
     * @author Claude
     */
    attach( link: Link, formerKey: string, isFormerDeleted: boolean )
    {
        if ( isFormerDeleted )
        {
            this.issuedKeys = this.issuedKeys.filter( ( issued ) => issued.key !== formerKey );
        }

        remembered.follow( link.id, link, this.key );
    }

    /**
     * Closes the link after its deletion: the administrator goes back to the search, the creator to the sign-in, and
     * this device forgets the link if it remembered it. A key issued during the session that still manages other
     * links stays in view, since it is shown nowhere else.
     *
     * @param isKeyDeleted Whether the key managed no other link, and was deleted with this one.
     * @author Claude
     */
    remove( isKeyDeleted: boolean )
    {
        this.deletedSlug = this.link?.slug ?? null;

        if ( this.link !== null )
        {
            const deleted = isKeyDeleted ? this.issuedKeyOf( this.link ) : undefined;

            const { slug } = this.link;

            this.issuedKeys = this.issuedKeys.filter( ( issued ) =>
                issued !== deleted && !( isKeyDeleted && issued.kind === "webhook" && issued.name === slug ) );
            remembered.forget( this.link.id );
            this.#dropDrafts( this.link.id );
        }

        this.link = null;

        if ( this.role === "owner" )
        {
            this.role = null;
            this.key = "";
            this.linkDrafts = [];
        }
    }

    /**
     * Takes the keys of one kind out of view, once the reader saved them.
     *
     * @param kind How the keys were issued.
     * @author Claude
     */
    dismissKeys( kind: IssuedKey[ "kind" ] )
    {
        this.issuedKeys = this.issuedKeys.filter( ( issued ) => issued.kind !== kind );
    }

    /**
     * Leaves the page or forgets the key now, or, while an issued key is still in view or a setting is not saved, holds
     * the departure for the reader to confirm in the leave dialog.
     *
     * @param leave Departure the reader asked for.
     * @author Claude
     */
    requestLeave( leave: () => void )
    {
        if ( this.issuedKeys.length > 0 || this.hasUnsavedChanges )
        {
            this.pendingLeave = leave;

            return;
        }

        leave();
    }

    /**
     * Leaves the link for the search of the administrator. The keys issued stay in view there.
     *
     * @author Claude
     */
    close()
    {
        this.link = null;
        this.deletedSlug = null;
    }

    /**
     * Shows a link of the search as the API answered it after an action of its row, of a selection or of a review.
     *
     * @param link Link the API answered.
     * @author Claude
     */
    updateResult( link: Link )
    {
        if ( this.results )
        {
            this.results.items = this.results.items.map( ( item ) => ( item.id === link.id ? { ...item, ...link } : item ) );
        }

        this.deletedSlug = null;
    }

    /**
     * Takes a report or a trust request out of the queue and of its count once it is reviewed, and shows its link in
     * the search as the review left it, as do the other rows of the queue about it.
     *
     * @param id UUID of the report or of the request.
     * @param link Link the API answered.
     * @author Claude
     */
    closeReview( id: string, link: Link )
    {
        const refresh = <T extends ReviewItem>( page: Page<T> ): Page<T> =>
        {
            const items = page.items.filter( ( item ) => item.id !== id );

            return {
                ...page,
                items: items.map( ( item ) => ( item.link.id === link.id ? { ...item, link } : item ) ),
                total: page.total - ( page.items.length - items.length )
            };
        };

        this.reviewsRevision++;

        if ( this.reviews )
        {
            this.reviews = {
                reports: refresh( this.reviews.reports ),
                trustRequests: refresh( this.reviews.trustRequests )
            };
        }

        this.updateResult( link );
    }

    /**
     * Drops a link deleted from its row of the search, from the page and from the count, and tells which one went
     * above the tabs. This device forgets it too if it remembered it.
     *
     * @param link Link deleted.
     * @author Claude
     */
    dropResult( link: Link )
    {
        if ( this.results )
        {
            this.results.items = this.results.items.filter( ( item ) => item.id !== link.id );
            this.results.total -= 1;
        }

        this.forgetLink( link.id );
        this.deletedSlug = link.slug;
    }

    /**
     * Forgets what this device and the page keep of a deleted link: its remembered key and what was typed in its
     * settings.
     *
     * @param linkId UUID of the link.
     * @author Claude
     */
    forgetLink( linkId: string )
    {
        remembered.forget( linkId );
        this.#dropDrafts( linkId );
    }

    /**
     * Drops what the page alone may hold once the reader left it for another page of the site: the keys shown once and
     * what was typed and not saved, which the leave dialog asked about. The key, the search and the link stay.
     *
     * @author Claude
     */
    pause()
    {
        this.reviewsRevision++;
        this.issuedKeys = [];
        this.deletedSlug = null;
        this.pendingLeave = null;
        this.settingsDraft = null;
        this.destinationDraft = null;
        this.linkDrafts = [];
    }

    /**
     * Forgets the key and the link, back to the sign-in.
     *
     * @author Claude
     */
    signOut()
    {
        this.role = null;
        this.key = "";
        this.query = "";
        this.stateFilter = "";
        this.sort = "";
        this.reviews = null;
        this.results = null;
        this.adminTab = "links";
        this.linkTab = "overview";
        this.settingsSection = null;
        this.pause();
        this.close();
    }

    /**
     * Drops what was typed in the settings of a deleted link.
     *
     * @param linkId UUID of the link.
     * @author Claude
     */
    #dropDrafts( linkId: string )
    {
        this.linkDrafts = this.linkDrafts.filter( ( draft ) => draft.linkId !== linkId );

        if ( this.destinationDraft?.linkId === linkId )
        {
            this.destinationDraft = null;
        }
    }

    /**
     * Shows the secret of a webhook the API just answered in place of the former one, and drops the one of a webhook
     * that is gone.
     *
     * @param link Link answered by the API.
     * @author Claude
     */
    #showWebhookSecret( link: Link )
    {
        const { webhook } = link.options;
        const secret = webhook?.secret ?? null;

        if ( webhook !== null && secret === null )
        {
            return;
        }

        const others = this.issuedKeys.filter( ( { kind, name } ) => kind !== "webhook" || name !== link.slug );

        this.issuedKeys = secret === null ? others : [ ...others, { kind: "webhook", name: link.slug, key: secret } ];
    }
}

/**
 * Session of the management page, shared by its components.
 *
 * @author Claude
 */
export const manager = new Manager();
