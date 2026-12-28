import suite from "./playwright.config.js";
import { SITE_URL } from "./tests/preview/recorder.js";
import { devices, defineConfig } from "@playwright/test";

/**
 * Records the animated preview of the README, with `npm run record-preview`. It builds and serves the site as the
 * end-to-end suite does, and stays out of `npm run test`, whose folder it does not share. The reduced motion keeps the
 * transitions out of the frames.
 *
 * @author Claude
 */
export default defineConfig( {
    ...suite,
    use: {
        ...devices[ "Desktop Chrome" ],
        locale: "en-GB",
        baseURL: SITE_URL,
        viewport: { width: 1024, height: 720 },
        timezoneId: "UTC",
        colorScheme: "dark",
        contextOptions: { reducedMotion: "reduce" }
    },
    retries: 0,
    testDir: "tests/preview",
    timeout: 180_000,
    reporter: "list",
    projects: [ { name: "preview" } ]
} );
