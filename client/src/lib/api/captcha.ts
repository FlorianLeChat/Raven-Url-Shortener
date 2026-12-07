import type { CaptchaChallenge } from "./types.js";
import { PUBLIC_API_URL, PUBLIC_CAPTCHA_ENABLED } from "$app/env/public";

/**
 * Gets an ALTCHA challenge from the API and solves its proof of work in Web Workers. The solver is
 * loaded on demand, so a site without CAPTCHA never downloads it.
 *
 * @returns `undefined` when the CAPTCHA is disabled, the base64 payload the API expects in the `captcha`
 * field, or `null` when the challenge could not be obtained or solved.
 * @author Claude
 */
export const solveCaptcha = async (): Promise<string | null | undefined> =>
{
    if ( !PUBLIC_CAPTCHA_ENABLED )
    {
        return undefined;
    }

    try
    {
        const response = await fetch( `${ PUBLIC_API_URL }/v1/captcha`, { cache: "no-store" } );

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
