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
    ]
} );
