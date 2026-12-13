import { shortUrl } from "./links.js";
import { downloadFile } from "./browser.js";
import * as m from "#lib/locales/messages.js";
import { shortener } from "#lib/state/shortener.svelte.js";

/**
 * Name of the text file holding the created links and their secrets.
 *
 * @author Claude
 */
const SECRETS_FILE = "raven-links.txt";

/**
 * Saves the created links in a text file, each with its target and, when it has them, its API key and webhook
 * secret, then marks these secrets as saved so leaving the results no longer asks to confirm.
 *
 * @author Claude
 */
export const saveSecrets = (): void =>
{
    const blocks = shortener.results.flatMap( ( result ) =>
    {
        const link = result.link;

        if ( link === null )
        {
            return [];
        }

        return [ [
            shortUrl( link.slug ),
            `${ m.results_file_target() }: ${ link.url }`,
            link.options.apiKey ? `${ m.results_api_key() }: ${ link.options.apiKey }` : null,
            link.options.webhook?.secret ? `${ m.results_webhook_secret() }: ${ link.options.webhook.secret }` : null
        ].filter( ( line ) => line !== null ).join( "\n" ) ];
    } );

    downloadFile( SECRETS_FILE, blocks.join( "\n\n" ) + "\n" );
    shortener.markSecretsSaved();
};
