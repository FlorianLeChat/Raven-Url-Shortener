import { handler } from "altcha-lib/workers/shared";
import { deriveKey } from "altcha-lib/algorithms/web/pbkdf2";

/**
 * Web Worker trying the counters of an ALTCHA challenge, started by `solveCaptcha()`. The PBKDF2 worker shipped with
 * `altcha-lib` derives its keys with `node:crypto`, which no browser has: this one uses the Web Crypto variant.
 *
 * @author Claude
 */
handler( { deriveKey } );
