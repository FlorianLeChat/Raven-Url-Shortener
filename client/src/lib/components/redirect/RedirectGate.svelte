<script lang="ts">
    /**
     * Visit of a short link, from the browser since the site is static: it asks the API for the link, then shows the
     * one screen that fits. A link the API trusts, or the visitor chose to trust, is followed at once, replacing this
     * page in the history so the back button does not bounce here. Any other link shows the warning; a protected link
     * asks for its password first; a link that cannot be followed says why on this page.
     *
     * A disabled link and a reported one, waiting for its review, are refused by the API (`403` before any password),
     * which says why in its message: the page shows them closed. A destination that is not `http:` or `https:` is
     * never followed nor linked.
     *
     * A screen that replaces another one after an action of the visitor (a password, a new attempt) takes the focus on
     * its title, since the button they pressed is gone.
     *
     * A link may name another server than the one of this site, which then answers for it. Whoever runs that server
     * decides what it says, so its trust opens nothing at once, nor does the choice a visitor made for the links of
     * this site, and its messages are replaced by the ones of the page.
     *
     * An address ending in `#report`, where the report page sends a visitor for a link held elsewhere, shows the
     * warning with its report form open, even for a trusted link: following it at once would leave no way to report it.
     *
     * The tab of the browser is named after the screen, so a dead end or a password never reads "Before you go".
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { tick, onMount } from "svelte";
    import A from "flowbite-svelte/A.svelte";
    import P from "flowbite-svelte/P.svelte";
    import { getLink } from "#lib/api/links.js";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import PasswordPrompt from "./PasswordPrompt.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { REPORT_FRAGMENT } from "#lib/utils/links.js";
    import { serverName } from "#lib/utils/api-server.js";
    import RedirectWarning from "./RedirectWarning.svelte";
    import { isTrustedByVisitor } from "#lib/utils/trust.js";
    import { server } from "#lib/state/api-server.svelte.js";
    import PageHead from "#lib/components/layout/PageHead.svelte";
    import { isHttpUrl, readReferrerHost } from "#lib/utils/url.js";
    import RedirectProblem, { PROBLEM_TITLES, type ProblemKind } from "./RedirectProblem.svelte";

    /**
     * Screen of the visit.
     *
     * @author Claude
     */
    type Screen =
        | { name: "loading" }
        | { name: "password"; error: string | null; checking: boolean }
        | { name: "warning"; link: Link }
        | { name: "leaving"; url: URL }
        | { name: "problem"; kind: ProblemKind; message: string };

    let { identifier }: { identifier: string } = $props();

    let screen = $state<Screen>( { name: "loading" } );
    let view = $state<HTMLElement>();

    const linkServer = $derived( server.ofLink( page.url ) );
    const otherServer = $derived( linkServer === null || server.isSiteServer( linkServer ) ? null : serverName( linkServer ) );

    const title = $derived.by( () =>
    {
        if ( screen.name === "problem" )
        {
            return PROBLEM_TITLES[ screen.kind ]();
        }

        return screen.name === "password" ? m.redirect_password_title() : m.redirect_page_title();
    } );

    /**
     * Whether the visitor came to report the link rather than to follow it.
     *
     * @author Claude
     */
    const isReporting = (): boolean => page.url.hash === REPORT_FRAGMENT;

    /**
     * Picks the screen of a link the API described: refused, followed at once, or shown with the warning.
     *
     * @param link Link answered by the API.
     * @author Claude
     */
    const showLink = ( link: Link ): void =>
    {
        if ( !isHttpUrl( link.url ) )
        {
            screen = { name: "problem", kind: "unsafe", message: "" };

            return;
        }

        const isTrusted = link.trusted || isTrustedByVisitor( link.id );

        if ( otherServer === null && isTrusted && !isReporting() )
        {
            const url = new URL( link.url );

            screen = { name: "leaving", url };
            location.replace( url.href );

            return;
        }

        screen = { name: "warning", link };
    };

    /**
     * Asks the API for the link, with the password typed by the visitor once one is asked. A password refused (`403`),
     * or locked after too many wrong ones (`429`), stays on the prompt with the message of the API.
     *
     * @param password Password typed by the visitor, or `undefined` for the first request.
     * @author Claude
     */
    const visit = async ( password?: string ): Promise<void> =>
    {
        if ( linkServer === null )
        {
            screen = { name: "problem", kind: "server", message: "" };

            return;
        }

        const result = await getLink( identifier, readReferrerHost(), password );

        if ( result.ok )
        {
            showLink( result.link );

            return;
        }

        if ( result.error === "network" )
        {
            screen = { name: "problem", kind: "network", message: "" };

            return;
        }

        const { status, error } = result;
        const isPasswordRefused = password !== undefined && ( status === 403 || status === 429 );

        if ( status === 401 || isPasswordRefused )
        {
            const refusal = otherServer === null ? error.message : m.redirect_server_password();

            screen = { name: "password", error: isPasswordRefused ? refusal : null, checking: false };

            return;
        }

        const kinds: Record<number, ProblemKind> = { 403: "closed", 404: "not_found", 410: "closed" };

        screen = { name: "problem", kind: kinds[ status ] ?? "failed", message: error.message };
    };

    /**
     * Visits the link again after an action of the visitor, then moves the focus to the title of the new screen. The
     * prompt keeps its own focus when the password is refused.
     *
     * @param password Password typed by the visitor, or `undefined` for a new attempt.
     * @author Claude
     */
    const visitAgain = async ( password?: string ): Promise<void> =>
    {
        await visit( password );
        await tick();

        if ( password === undefined || screen.name !== "password" )
        {
            view?.querySelector( "h1" )?.focus();
        }
    };

    /**
     * Sends the typed password, keeping the prompt while the API checks it.
     *
     * @param password Password typed by the visitor.
     * @author Claude
     */
    const unlock = ( password: string ): void =>
    {
        screen = { name: "password", error: null, checking: true };

        void visitAgain( password );
    };

    /**
     * Starts the visit again from the first request, after the server could not be reached or failed.
     *
     * @author Claude
     */
    const retry = (): void =>
    {
        screen = { name: "loading" };

        void visitAgain();
    };

    onMount( () =>
    {
        void visit();
    } );
</script>

<PageHead
    title={m.common_page_title( { title, site: m.common_site_name() } )}
    description={m.redirect_description()}
/>

<div bind:this={view}>
    {#if screen.name === "loading"}
        <P class="flex min-h-dvh items-start gap-3 text-zinc-600 dark:text-zinc-400" role="status">
            <Spinner size="5" color="gray" />
            {m.redirect_loading()}
        </P>
    {:else if screen.name === "leaving"}
        <P class="flex flex-wrap items-center gap-x-3 gap-y-1 text-zinc-600 dark:text-zinc-400" role="status">
            <Spinner size="5" color="gray" />
            {m.redirect_leaving( { host: screen.url.hostname } )}

            <A class="font-medium text-primary-700 dark:text-primary-400" href={screen.url.href} rel="noreferrer">
                {m.redirect_leaving_manual()}
            </A>
        </P>
    {:else if screen.name === "password"}
        <PasswordPrompt error={screen.error} checking={screen.checking} serverName={otherServer} onunlock={unlock} />
    {:else if screen.name === "warning"}
        <RedirectWarning link={screen.link} serverName={otherServer} reporting={isReporting()} />
    {:else}
        <RedirectProblem kind={screen.kind} {identifier} message={screen.message} serverName={otherServer} onretry={retry} />
    {/if}
</div>
