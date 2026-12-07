import { defineEnvVars } from "@sveltejs/kit/env";

/**
 * Public variables of the client, inlined when the site is built: each deployment builds its own image. A missing
 * optional value falls back to a default, so a build without analytics settings still works.
 *
 * @author Claude
 */
export const variables = defineEnvVars( {
    PUBLIC_API_URL: {
        public: true,
        static: true,
        description: "Public address of the Raven API, without a trailing slash."
    },
    PUBLIC_CAPTCHA_ENABLED: {
        public: true,
        static: true,
        schema: ( value ) => value === "true",
        description: "Whether visitors solve the ALTCHA challenge before creating or reporting a link."
    },
    PUBLIC_VERSION: {
        public: true,
        static: true,
        schema: ( value ) => value || "0.0.1",
        description: "Version of the application shown in the footer (set by the CI)."
    },
    PUBLIC_ANALYTICS_ENABLED: {
        public: true,
        static: true,
        schema: ( value ) => value === "true",
        description: "Whether the Umami analytics scripts are loaded."
    },
    PUBLIC_ANALYTICS_ENDPOINT: {
        public: true,
        static: true,
        schema: ( value ) => value,
        description: "Base URL of the Umami instance serving the analytics scripts."
    },
    PUBLIC_ANALYTICS_PROJECT_ID: {
        public: true,
        static: true,
        schema: ( value ) => value,
        description: "Umami website identifier."
    },
    PUBLIC_ANALYTICS_ENVIRONMENT: {
        public: true,
        static: true,
        schema: ( value ) => value || "development",
        description: "Environment name reported to Umami with each event."
    },
    PUBLIC_ANALYTICS_RESPECT_DNT: {
        public: true,
        static: true,
        schema: ( value ) => value !== "false",
        description: "Whether analytics honour the visitor's Do Not Track and Global Privacy Control signals."
    }
} );
