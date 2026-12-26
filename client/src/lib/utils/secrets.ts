import { shortUrl } from "./links.js";
import { downloadFile } from "./browser.js";
import * as m from "#lib/locales/messages.js";
import { shortener } from "#lib/state/shortener.svelte.js";
import { manager, type IssuedKey } from "#lib/state/manager.svelte.js";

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
        const { link, apiKey } = result;

        if ( link === null )
        {
            return [];
        }

        return [ [
            shortUrl( link.slug ),
            `${ m.results_file_target() }: ${ link.url }`,
            apiKey ? `${ m.results_api_key() }: ${ apiKey }` : null,
            link.options.webhook?.secret ? `${ m.results_webhook_secret() }: ${ link.options.webhook.secret }` : null
        ].filter( ( line ) => line !== null ).join( "\n" ) ];
    } );

    downloadFile( SECRETS_FILE, blocks.join( "\n\n" ) + "\n" );
    shortener.markSecretsSaved();
};

/**
 * Saves the keys the management page issued during the session in a text file, each under the short link it manages, or
 * after its holder for an access key.
 *
 * @param kind How the keys to save were issued, every kind by default.
 * @author Claude
 */
export const saveIssuedKeys = ( kind?: IssuedKey[ "kind" ] ): void =>
{
    const issuedKeys = manager.issuedKeys.filter( ( issued ) => kind === undefined || issued.kind === kind );

    const blocks = issuedKeys.map( ( { kind: origin, name, key } ) =>
    {
        const label = origin === "webhook" ? m.results_webhook_secret() : m.results_api_key();
        const heading = origin === "access" ? m.keys_created_title( { name } ) : `${ shortUrl( name ) }\n${ label }`;

        return `${ heading }: ${ key }`;
    } );

    downloadFile( SECRETS_FILE, blocks.join( "\n\n" ) + "\n" );
};
