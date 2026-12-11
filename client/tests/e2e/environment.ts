/**
 * Address of the API the suite builds the site against. The `.test` top-level domain is reserved and never resolves,
 * so a request the suite forgot to mock fails instead of reaching a real server.
 *
 * @author Claude
 */
export const API_URL = "https://api.raven.test";

/**
 * Public variables the site is built with for the suite. Vite gives the variables of the process precedence over the
 * `.env` files, so a developer's `.env.local` never changes what the suite tests: the anti-robot check is on, as in
 * production, so its request is exercised, and the analytics script is never loaded.
 *
 * @author Claude
 */
export const BUILD_ENV = {
    PUBLIC_API_URL: API_URL,
    PUBLIC_VERSION: "1.2.3",
    PUBLIC_CAPTCHA_ENABLED: "true",
    PUBLIC_ANALYTICS_ENABLED: "false"
};
