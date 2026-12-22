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
     * Dead end of a short link that cannot be followed, said on the page itself rather than in a toast on another
     * one: the visitor reads why where they landed, with the identifier they followed, and the ways out. A missing
     * link names that identifier in mono. A closed link (expired, out of visits, disabled or under review) and a
     * failure of the API show the message of the API, already translated; that failure and a server that could
     * not be reached offer to try again. For a link kept on another server, the words are the ones of this site and
     * name that server: anyone can run one, and its own message would read as if this site said it. A link that is closed
     * or unsafe stays so whatever the visitor does here, so the text ends on whom to ask for another one.
     *
     * @author Claude
     */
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
    const keyword = $derived( kind === "not_found" ? m.error_keyword_not_found() : m.error_keyword_generic() );
</script>

{#snippet retry()}
    <Button class={GLOW_BUTTON} color="primary" size="lg" shadow onclick={onretry}>
        {m.common_retry()}
    </Button>
{/snippet}

<RavenNotice {keyword} title={PROBLEM_TITLES[ kind ]()} actions={canRetry ? retry : undefined}>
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
