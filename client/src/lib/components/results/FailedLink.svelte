<script lang="ts">
    /**
     * One address the API refused, with the reason it gave. The reader can correct the address and its custom slug in
     * place, an empty slug asking for a random one, and send it again. A suspected address and one leading back to the
     * shortener would be refused again as they are, so their retry shows only with the fields open. From 768px its
     * columns follow those of a created link, the badge under theirs; below, the badge and the buttons share one line
     * under the message. An address leading back to the shortener (`418` from the API) keeps the plain message of the
     * API, below a line of the raven beside its peeking mark, and its badge names the status, "I'm a teapot", instead
     * of "Failed". The fields form a form, so Enter sends the address again, and Cancel puts back what was refused.
     * What the site can already tell is wrong shows under them. When the key the reader holds was refused, the retry
     * creates the link with a new key, and its button says so.
     *
     * @author Claude
     */
    import { asset } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { access } from "#lib/state/access.svelte.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import { ADDRESS_PROBLEMS } from "#lib/config/shortener.js";
    import type { LinkResult } from "#lib/state/shortener.svelte.js";
    import { completeScheme, findAddressProblem } from "#lib/utils/url.js";
    import SafeBrowsingAdvisory from "#lib/components/ui/SafeBrowsingAdvisory.svelte";

    let {
        result = $bindable(),
        busy,
        sending,
        isFollowed,
        onretry
    }: { result: LinkResult; busy: boolean; sending: boolean; isFollowed: boolean; onretry: () => void } = $props();

    let editing = $state( false );
    let refused = { url: "", slug: "" };

    const messageId = $props.id();
    const urlId = `${ messageId }-url`;
    const editId = `${ messageId }-edit`;
    const problemId = `${ messageId }-problem`;
    const problem = $derived( findAddressProblem( result.row.url, result.row.slug, access.slugLength ) );
    const needsCorrection = $derived( result.isSuspected || result.isSelfReference );
    const canRetry = $derived( !busy && problem === null );
    const retryLabel = $derived( result.errorCode === "key" ? m.results_key_retry() : m.common_retry() );
    const codeMessages = { network: m.common_error_network, captcha: m.common_error_captcha, key: m.results_key_refused };
    const message = $derived( result.errorCode ? codeMessages[ result.errorCode ]() : result.error );

    /**
     * Opens the fields of the address and moves the focus to the first one, since the button is gone.
     *
     * @author Claude
     */
    const edit = (): void =>
    {
        refused = { url: result.row.url, slug: result.row.slug };
        editing = true;
        void focusAfterUpdate( urlId );
    };

    /**
     * Puts back the refused address and closes the fields.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        result.row.url = refused.url;
        result.row.slug = refused.slug;
        editing = false;
        void focusAfterUpdate( editId );
    };

    /**
     * Sends the address again, unless something is still wrong with it.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const send = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();

        if ( canRetry )
        {
            onretry();
        }
    };
</script>

<li
    class={[
        "border-b border-zinc-200 bg-red-50 px-4 py-3 last:border-b-0 md:col-span-full md:grid md:grid-cols-subgrid dark:border-zinc-800 dark:bg-red-950/30",
        !isFollowed && "last:rounded-b-xl"
    ]}
>
    <form class="grid grid-cols-[minmax(0,1fr)] items-center gap-3 md:col-span-full md:grid-cols-subgrid" onsubmit={send}>
        <div class="min-w-0">
            {#if editing}
                <div class="grid gap-2 lg:grid-cols-[minmax(0,1fr)_9rem]">
                    <Input
                        id={urlId}
                        class="font-sans"
                        type="url"
                        bind:value={result.row.url}
                        onchange={() => ( result.row.url = completeScheme( result.row.url ) )}
                        aria-invalid={problem !== null && problem !== "slug"}
                        aria-label={m.results_fix_label()}
                        aria-describedby={problem === null ? messageId : problemId}
                    />

                    <Input
                        class="font-mono"
                        bind:value={result.row.slug}
                        aria-invalid={problem === "slug"}
                        placeholder={m.addresses_slug_random()}
                        aria-label={m.results_fix_slug_label()}
                        aria-describedby={problem === null ? messageId : problemId}
                    />
                </div>

                <P class="mt-1.5 text-sm text-red-700 empty:absolute dark:text-red-400" id={problemId} role="status">
                    {problem === null ? "" : ADDRESS_PROBLEMS[ problem ]()}
                </P>
            {:else}
                <span class="block truncate text-sm" title={result.row.url}>{result.row.url}</span>

                {#if result.row.slug.trim() !== ""}
                    <span class="block truncate font-mono text-xs text-zinc-600 dark:text-zinc-400" title={result.row.slug}>/{result.row.slug}</span>
                {/if}
            {/if}

            {#if result.isSelfReference}
                <P class="mt-2 flex items-center gap-2 text-sm text-zinc-700 dark:text-zinc-300">
                    <img
                        class="size-6 shrink-0 rounded-md motion-safe:animate-peek"
                        src={asset( "assets/images/raven.png" )}
                        alt=""
                        width="24"
                        height="24"
                    />
                    {m.results_self_reference()}
                </P>
            {/if}

            <P
                class="mt-1 flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400"
                id={messageId}
                role="status"
            >
                <Icon name="error" class="mt-0.75 size-3.5 shrink-0" />
                {message}
            </P>

            {#if result.isSuspected}
                <div class="ps-5">
                    <SafeBrowsingAdvisory contestable />
                </div>
            {/if}
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 md:contents">
            <div>
                <Badge class="whitespace-nowrap" color="red" rounded>
                    {result.isSelfReference ? m.results_state_teapot() : m.results_state_failed()}
                </Badge>
            </div>

            <div class="flex flex-wrap gap-1.5 md:justify-end">
                {#if editing}
                    <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={busy} onclick={cancel}>
                        {m.common_cancel()}
                    </Button>
                {:else}
                    <Button
                        id={editId}
                        class="min-h-11 min-w-11 sm:min-h-0"
                        size="xs"
                        color="alternative"
                        disabled={busy}
                        onclick={edit}
                        aria-label={m.common_named_action( { action: m.results_fix(), name: result.row.url } )}
                    >
                        {m.results_fix()}
                    </Button>
                {/if}

                {#if editing || !needsCorrection}
                    <Button
                        class="min-h-11 gap-1.5 sm:min-h-0"
                        type="submit"
                        size="xs"
                        color="alternative"
                        disabled={!canRetry}
                        aria-label={m.common_named_action( { action: retryLabel, name: result.row.url } )}
                    >
                        {#if sending}
                            <Spinner size="4" color="gray" />
                        {/if}

                        {retryLabel}
                    </Button>
                {/if}
            </div>
        </div>
    </form>
</li>
