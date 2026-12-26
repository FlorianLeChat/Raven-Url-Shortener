<script lang="ts" module>
    import * as m from "#lib/locales/messages.js";

    /**
     * Why the link cannot be followed.
     *
     * @author Claude
     */
    export type ProblemKind = "not_found" | "closed" | "unsafe" | "server" | "network" | "failed";

    /**
     * Title of each dead end, on the page and in the tab of the browser.
     *
     * @author Claude
     */
    export const PROBLEM_TITLES: Record<ProblemKind, () => string> = {
        not_found: m.redirect_not_found_title,
        closed: m.redirect_closed_title,
        unsafe: m.redirect_unsafe_title,
        server: m.redirect_server_invalid_title,
        network: m.redirect_network_title,
        failed: m.redirect_failed_title
    };
</script>

<script lang="ts">
    /**
     * Dead end of a short link that cannot be followed, said on the page itself rather than in a toast on another one:
     * the visitor reads why where they landed, with the identifier they followed, and the ways out. A missing link
     * names that identifier in mono. A closed link (expired, out of visits, disabled or under review) and a failure of
     * the API show the message of the API, already translated; that failure and a server that could not be reached
     * offer to try again. For a link kept on another server, the words are the ones of this site and name that server:
     * anyone can run one, and its own message would read as if this site said it. A link that is closed or unsafe stays
     * so whatever the visitor does here, so the text ends on whom to ask for another one, and a closed link of this
     * site leads its creator to its management. The dead ends that trying again cannot lift also lead to the help, and
     * neither button there stands out: the visitor came for the link, which the text says how to get.
     *
     * @author Claude
     */
    import { resolve } from "$app/paths";
    import A from "flowbite-svelte/A.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import RavenNotice from "#lib/components/ui/RavenNotice.svelte";

    let {
        kind,
        identifier,
        message = "",
        serverName = null,
        onretry
    }: { kind: ProblemKind; identifier: string; message?: string; serverName?: string | null; onretry: () => void } = $props();

    const fixedMessages: Partial<Record<ProblemKind, () => string>> = {
        unsafe: m.redirect_unsafe_message,
        server: m.redirect_server_invalid,
        network: m.redirect_network_message
    };

    const serverMessages: Partial<Record<ProblemKind, ( inputs: { server: string } ) => string>> = {
        closed: m.redirect_server_closed,
        failed: m.redirect_server_failed,
        network: m.redirect_server_network
    };

    const text = $derived( ( serverName === null ? undefined : serverMessages[ kind ]?.( { server: serverName } ) )
        ?? fixedMessages[ kind ]?.() ?? message );
    const isFinal = $derived( kind === "closed" || kind === "unsafe" );
    const canRetry = $derived( kind === "network" || kind === "failed" );
    const wayLink = "inline-flex min-h-11 items-center font-medium text-primary-700 sm:min-h-6 dark:text-primary-400";
    const keyword = $derived( kind === "not_found" ? m.error_keyword_not_found() : m.error_keyword_generic() );
</script>

{#snippet retry()}
    <Button class={GLOW_BUTTON} color="primary" size="lg" shadow onclick={onretry}>
        {m.common_retry()}
    </Button>

    <Button color="alternative" size="lg" href={resolve( "/" )}>{m.error_home()}</Button>
{/snippet}

{#snippet leave()}
    <Button color="alternative" size="lg" href={resolve( "/" )}>{m.error_home()}</Button>

    <Button color="alternative" size="lg" href={resolve( "/shorten" )}>{m.header_shorten()}</Button>
{/snippet}

{#snippet ways()}
    <span class="flex flex-wrap gap-x-5">
        {#if kind === "closed" && serverName === null}
            <A class={wayLink} href={resolve( `/manage?link=${ encodeURIComponent( identifier ) }` )}>
                {m.redirect_closed_manage()}
            </A>
        {/if}

        <A class={wayLink} href={resolve( "/help#broken" )}>{m.redirect_help_broken()}</A>
    </span>
{/snippet}

<RavenNotice {keyword} title={PROBLEM_TITLES[ kind ]()} actions={canRetry ? retry : leave} footer={canRetry ? undefined : ways}>
    {#if kind === "not_found" && serverName !== null}
        {m.redirect_server_not_found( { server: serverName, slug: identifier } )}
    {:else if kind === "not_found"}
        {m.redirect_not_found_before()}
        <code class="font-mono text-base wrap-anywhere text-zinc-950 dark:text-zinc-50">{identifier}</code>{m.redirect_not_found_after()}
    {:else}
        {text}

        {#if isFinal}
            {m.redirect_ask_sender()}
        {/if}
    {/if}
</RavenNotice>
