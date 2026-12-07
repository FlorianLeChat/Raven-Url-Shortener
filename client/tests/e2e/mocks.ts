import { createHash } from "node:crypto";
import type { Page } from "@playwright/test";

/**
 * Answers `GET /v1/captcha` with an ALTCHA challenge solved at its first number, so the browser solves it at once
 * when the build enables the check, and never asks a real server. Every spec that sends a form guarded by the check
 * calls it before the first request.
 *
 * @param page Page of the test.
 * @author Claude
 */
export const serveCaptcha = ( page: Page ) =>
    page.route( "**/v1/captcha", ( route ) => route.fulfill( { json: {
        salt: "raven",
        algorithm: "SHA-256",
        challenge: createHash( "sha256" ).update( "raven0" ).digest( "hex" ),
        maxnumber: 10,
        signature: "test"
    } } ) );
