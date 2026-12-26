import { access } from "./access.svelte.js";
import { server } from "./api-server.svelte.js";
import { getInstance } from "#lib/api/instance.js";
import { PUBLIC_API_URL } from "$app/env/public";
import type { LegalSettings, PrivacySettings } from "#lib/api/types.js";
import { DEFAULT_PRIVACY, EMPTY_LEGAL_FACTS } from "#lib/config/legal.js";

/**
 * Facts the legal documents state about who runs this site and how it treats the personal data. They always come from the server of the site, even while the
 * reader uses one of their own: that server belongs to someone else, who does not publish this site.
 *
 * @author Claude
 */
class SiteLegal
{
    /** Facts read for a reader who uses another server, `null` until then. */
    #read = $state<LegalSettings | null>( null );

    /** Facts of the site, `null` until the API answers. */
    facts = $derived( access.legal ?? this.#read );

    /** Privacy read for a reader who uses another server, `null` until then. */
    #readPrivacy = $state<PrivacySettings | null>( null );

    /** What the site declares and logs, nothing declared and masked logs until the API answers. */
    privacy = $derived( access.privacy ?? this.#readPrivacy ?? DEFAULT_PRIVACY );

    /** Whether the last reading got no usable answer from the API. */
    unavailable = $state( false );

    /**
     * Reads the facts of the site. A reader who uses its server already has them in the answer every page asks for. For
     * the others, the request to the server of the site carries no key. Call it from `onMount` only.
     */
    async load(): Promise<void>
    {
        this.unavailable = false;

        if ( server.isOwn )
        {
            await access.load();
        }
        else
        {
            const result = await getInstance( {}, PUBLIC_API_URL );

            this.#read = result.ok ? { ...EMPTY_LEGAL_FACTS, ...result.data.legal } : this.#read;
            this.#readPrivacy = result.ok ? { ...DEFAULT_PRIVACY, ...result.data.privacy } : this.#readPrivacy;
        }

        this.unavailable = this.facts === null;
    }
}

/**
 * Facts of the legal documents, shared by the three legal pages, the help and the home page.
 *
 * @author Claude
 */
export const siteLegal = new SiteLegal();
