<script lang="ts">
    /**
     * One address the API refused, with the reason it gave. The reader can correct the address and its custom
     * slug in place, an empty slug asking for a random one, and send it again; the links already created stay as they
     * are, which a line under the message says only when there are some. From 768px its columns follow those of a
     * created link, the badge under theirs; below, the badge and the buttons share one line under the message.
     * An address leading back to the shortener (`418` from the API) keeps the plain message of the API, below a line
     * of the raven beside its peeking mark, and its badge names the status, "I'm a teapot", instead of "Failed".
     * When the key the reader holds was refused, the retry creates the link with a new key, and its button says so.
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
    import { findAddressProblem } from "#lib/utils/url.js";
    import { focusAfterUpdate } from "#lib/utils/browser.js";
    import type { LinkResult } from "#lib/state/shortener.svelte.js";

    let {
        result = $bindable(),
        busy,
        othersKept,
        onretry
    }: { result: LinkResult; busy: boolean; othersKept: boolean; onretry: () => void } = $props();

    let editing = $state( false );

    const messageId = $props.id();
    const urlId = `${ messageId }-url`;
    const canRetry = $derived( !busy && findAddressProblem( result.row.url, result.row.slug ) === null );
    const codeMessages = { network: m.common_error_network, captcha: m.common_error_captcha, key: m.results_key_refused };
    const message = $derived( result.errorCode ? codeMessages[ result.errorCode ]() : result.error );

    /**
     * Opens the fields of the address and moves the focus to the first one, since the button is gone.
     *
     * @author Claude
     */
    const edit = (): void =>
    {
        editing = true;
        void focusAfterUpdate( urlId );
    };
</script>

<li class="border-b md:col-span-full md:grid md:grid-cols-subgrid border-zinc-200 bg-red-50 px-4 py-3 last:rounded-b-xl last:border-b-0 dark:border-zinc-800 dark:bg-red-950/30">
    <div class="grid items-center gap-3 md:col-span-full md:grid-cols-subgrid">
        <div class="min-w-0">
            {#if editing}
                <div class="grid gap-2 lg:grid-cols-[minmax(0,1fr)_9rem]">
                    <Input
                        id={urlId}
                        class="font-sans"
                        type="url"
                        bind:value={result.row.url}
                        aria-label={m.results_fix_label()}
                        aria-describedby={messageId}
                    />

                    <Input
                        class="font-mono"
                        bind:value={result.row.slug}
                        placeholder={m.addresses_slug_random()}
                        aria-label={m.results_fix_slug_label()}
                        aria-describedby={messageId}
                    />
                </div>
            {:else}
                <span class="block truncate text-sm">{result.row.url}</span>

                {#if result.row.slug.trim() !== ""}
                    <span class="block truncate font-mono text-xs text-zinc-600 dark:text-zinc-400">/{result.row.slug}</span>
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

            {#if othersKept}
                <P class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">{m.results_others_kept()}</P>
            {/if}
        </div>

        <div class="flex items-center justify-between gap-3 md:contents">
            <div>
                <Badge color="red" rounded>
                    {result.isSelfReference ? m.results_state_teapot() : m.results_state_failed()}
                </Badge>
            </div>

            <div class="flex gap-1.5 md:justify-end">
                {#if !editing}
                    <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" onclick={edit}>
                        {m.results_fix()}
                    </Button>
                {/if}

                <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={!canRetry} onclick={onretry}>
                    {result.errorCode === "key" ? m.results_key_retry() : m.common_retry()}
                </Button>
            </div>
        </div>
    </div>
</li>
