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
            preprocess: vitePreprocess()
        } ),
        tailwindcss(),
        paraglideVitePlugin( {
            outdir: "./src/lib/locales",
            project: "./locales/.inlang",
            strategy: [ "localStorage", "preferredLanguage", "baseLocale" ],
            localStorageKey: "raven:locale"
        } )
    ],
    build: {
        rolldownOptions: {
            // Flowbite components import each other through the package barrel, which evaluates the theme of every
            // component in the library; marking its files free of side effects lets Rolldown drop the unused ones.
            treeshake: { moduleSideEffects: ( id ) => !id.includes( "/flowbite-svelte/dist/" ) }
        }
    }
} );
