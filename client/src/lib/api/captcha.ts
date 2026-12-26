import { READ_TIMEOUT } from "#lib/config/api.js";
import type { CaptchaChallenge } from "./types.js";
import { server } from "#lib/state/api-server.svelte.js";

/**
 * Gets an ALTCHA challenge from the API and solves its proof of work in Web Workers. The solver is
 * loaded on demand, so a site without CAPTCHA never downloads it.
 *
 * @param enabled Whether the instance asks for the anti-robot check (see `access.captchaEnabled`).
 * @returns `undefined` when the CAPTCHA is disabled, the base64 payload the API expects in the `captcha`
 * field, or `null` when the challenge could not be obtained or solved.
 * @author Claude
 */
export const solveCaptcha = async ( enabled: boolean ): Promise<string | null | undefined> =>
{
    if ( !enabled )
    {
        return undefined;
    }

    try
    {
        const response = await fetch( `${ server.apiUrl }/v1/captcha`, {
            cache: "no-store",
            signal: AbortSignal.timeout( READ_TIMEOUT )
        } );

        if ( !response.ok )
        {
            return null;
        }

        const challenge = ( await response.json() ) as CaptchaChallenge;
        const { solveChallengeWorkers } = await import( "altcha-lib" );
        const { default: CaptchaWorker } = await import( "altcha-lib/worker?worker" );
        const solution = await solveChallengeWorkers(
            () => new CaptchaWorker(),
            navigator.hardwareConcurrency,
            challenge.challenge,
            challenge.salt,
            challenge.algorithm,
            challenge.maxnumber
        );

        if ( !solution )
        {
            return null;
        }

        return btoa( JSON.stringify( {
            salt: challenge.salt,
            number: solution.number,
            algorithm: challenge.algorithm,
            challenge: challenge.challenge,
            signature: challenge.signature
        } ) );
    }
    catch
    {
        return null;
    }
};
