import { defineEnvVars } from "@sveltejs/kit/env";

/**
 * Public variables of the client, inlined when the site is built: each deployment builds its own image. The other
 * settings of the website (the anti-robot check, the analytics, the version) are read from the API at runtime (see
 * `access`), so the administrator changes them without a new build.
 *
 * @author Claude
 */
export const variables = defineEnvVars( {
    PUBLIC_API_URL: {
        public: true,
        static: true,
        description: "Public address of the Raven API, without a trailing slash."
    }
} );
