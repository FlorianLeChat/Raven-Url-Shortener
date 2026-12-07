import { defineConfig } from "vite";
import tailwindcss from "@tailwindcss/vite";
import { sveltekit } from "@sveltejs/kit/vite";
import adapter from "@sveltejs/adapter-static";
import { paraglideVitePlugin } from "@inlang/paraglide-js";
import { vitePreprocess } from "@sveltejs/vite-plugin-svelte";

export default defineConfig( {
    plugins: [
        sveltekit( {
            adapter: adapter( { fallback: "404.html" } ),
            paths: {
                // @ts-expect-error Needed for GitLab Pages generation.
                base: process.argv.includes( "dev" ) ? "" : process.env.BASE_PATH
            },
            preprocess: vitePreprocess()
        } ),
        tailwindcss(),
        paraglideVitePlugin( {
            outdir: "./src/lib/locales",
            project: "./locales/.inlang",
            strategy: [ "localStorage", "preferredLanguage", "baseLocale" ],
            localStorageKey: "raven:locale"
        } )
    ]
} );
