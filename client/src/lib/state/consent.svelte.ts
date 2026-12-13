import { LEGAL_VERSION } from "#lib/config/legal.js";

/**
 * Key of the stored consent, prefixed with the site name so it never meets the key of another site served from
 * the same origin.
 *
 * @author Claude
 */
const STORAGE_KEY = "raven:consent";

/**
 * Acceptance of the legal notice, the terms of use and the privacy policy, required before creating links. The
 * browser keeps the version of the documents the reader accepted, nothing else: once the documents change, the
 * stored version no longer matches and the reader is asked again, told that the documents changed since.
 *
 * @author Claude
 */
class Consent
{
    /** Whether the reader accepted the documents in force. */
    accepted = $state( false );

    /** Whether the reader accepted an earlier version of the documents, which changed since. */
    outdated = $state( false );

    /**
     * Reads the stored consent. Call it from `onMount` only. A storage the browser refuses reads as no consent.
     */
    sync()
    {
        try
        {
            const stored = localStorage.getItem( STORAGE_KEY );

            this.accepted = stored === LEGAL_VERSION;
            this.outdated = stored !== null && !this.accepted;
        }
        catch
        {
            this.accepted = false;
            this.outdated = false;
        }
    }

    /**
     * Gives or withdraws the consent, then remembers it. A storage the browser refuses (private browsing, blocked
     * cookies) only loses the memory of the choice: the consent still holds until the page is left.
     *
     * @param accepted Whether the reader accepts the documents.
     */
    set( accepted: boolean )
    {
        this.accepted = accepted;
        this.outdated = false;

        try
        {
            if ( accepted )
            {
                localStorage.setItem( STORAGE_KEY, LEGAL_VERSION );
            }
            else
            {
                localStorage.removeItem( STORAGE_KEY );
            }
        }
        catch
        {
            return;
        }
    }
}

/**
 * Shared consent state.
 *
 * @author Claude
 */
export const consent = new Consent();
