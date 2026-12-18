<script lang="ts">
    /**
     * Root layout. The prerendered page carries the base locale, while the browser picks the visitor's preferred
     * one: `onMount` writes that locale into the `lang` and `dir` attributes so they match the rendered text. The
     * icons and the web app manifest are the Next.js site's, linked through `asset()` so they follow the base path
     * of the deployment. The page column stretches so the footer stays at the bottom of a short page, and clips what
     * spills past the sides of the viewport, such as the blurred glow behind the home preview, so it never adds a
     * horizontal scroll; `clip` rather than `hidden` keeps the header sticky. Every page listens for the secret word
     * of the hidden terminal. A client-side navigation to another page runs inside a view transition, animated by
     * `app.css`; reaching the page already open moves nothing, so it is left alone. Leaving an error page swaps at
     * once: WebKit closes the tab when a view transition starts from one. A redirect swaps at once too (see
     * redirectTo()). Every page reads the instance once mounted (see `access`): its version, its anti-robot check and
     * the analytics the administrator turned on, which load on every page but the management and setup ones.
     * An instance not set up yet sends its main pages to its setup page (see SetupGuard).
     *
     * The first stop of the keyboard is a link to the main content of the page, the `content` element of every
     * page, hidden until it takes the focus. It is hand-written, since Flowbite has no skip link: it shows as a
     * primary button above the header.
     *
     * @author Claude
     */
    import "../app.css";
    import { onMount } from "svelte";
    import { page } from "$app/state";
    import { asset } from "$app/paths";
    import { onNavigate } from "$app/navigation";
    import * as m from "#lib/locales/messages.js";
    import { locale } from "#lib/state/locale.svelte.js";
    import { access } from "#lib/state/access.svelte.js";
    import { isRedirecting } from "#lib/utils/redirect.js";
    import { runViewTransition } from "#lib/utils/motion.js";
    import { getTextDirection } from "#lib/locales/runtime.js";
    import SetupGuard from "#lib/components/setup/SetupGuard.svelte";
    import SiteHeader from "#lib/components/layout/SiteHeader.svelte";
    import SiteFooter from "#lib/components/layout/SiteFooter.svelte";
    import AnalyticsScripts from "#lib/components/layout/AnalyticsScripts.svelte";
    import HyperloopTrigger from "#lib/components/hyperloop/HyperloopTrigger.svelte";

    let { children } = $props();

    onMount( () =>
    {
        document.documentElement.lang = locale.current;
        document.documentElement.dir = getTextDirection( locale.current );

        void access.load();
    } );

    onNavigate( ( navigation ) =>
    {
        const destination = navigation.to?.url.pathname;
        const staysOnPage = destination === undefined || destination === navigation.from?.url.pathname;
        const leavesErrorPage = page.error !== null;

        if ( staysOnPage || leavesErrorPage || isRedirecting() )
        {
            return;
        }

        return runViewTransition( "page", () => navigation.complete );
    } );
</script>

<svelte:head>
    <link rel="icon" href={asset( "assets/favicons/favicon.svg" )} type="image/svg+xml" sizes="any" />
    <link rel="icon" href={asset( "assets/favicons/16x16.webp" )} type="image/webp" sizes="16x16" />
    <link rel="icon" href={asset( "assets/favicons/32x32.webp" )} type="image/webp" sizes="32x32" />
    <link rel="icon" href={asset( "assets/favicons/48x48.webp" )} type="image/webp" sizes="48x48" />
    <link rel="icon" href={asset( "assets/favicons/192x192.webp" )} type="image/webp" sizes="192x192" />
    <link rel="icon" href={asset( "assets/favicons/512x512.webp" )} type="image/webp" sizes="512x512" />
    <link rel="apple-touch-icon" href={asset( "assets/favicons/180x180.webp" )} type="image/webp" sizes="180x180" />
    <link rel="manifest" href={asset( "manifest.webmanifest" )} />
</svelte:head>

<div class="flex min-h-dvh flex-col overflow-x-clip">
    <a
        class={[
            "sr-only rounded-lg bg-primary-700 text-sm font-medium text-white dark:bg-primary-600",
            "focus:not-sr-only focus:fixed focus:start-4 focus:top-2 focus:z-50 focus:px-4 focus:py-2.5"
        ]}
        href="#content"
    >
        {m.common_skip()}
    </a>

    <SiteHeader />

    {@render children()}

    <SiteFooter />
</div>

<SetupGuard />

<HyperloopTrigger />

<AnalyticsScripts />
