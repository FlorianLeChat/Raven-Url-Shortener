<script lang="ts">
    /**
     * One address the API refused, with the reason it gave. The reader can correct the address in place
     * and send it again; the links already created stay as they are, which the row says only when there are some.
     * Under 768px the badge and the buttons share one line instead of stacking under the message.
     *
     * @author Claude
     */
    import * as m from "#lib/locales/messages.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { findAddressProblem } from "#lib/utils/url.js";
    import type { LinkResult } from "#lib/state/shortener.svelte.js";

    let {
        result = $bindable(),
        busy,
        othersKept,
        onretry
    }: { result: LinkResult; busy: boolean; othersKept: boolean; onretry: () => void } = $props();

    let editing = $state( false );

    const messageId = $props.id();
    const canRetry = $derived( !busy && findAddressProblem( result.row.url, result.row.slug ) === null );
    const codeMessages = { network: m.common_error_network, captcha: m.common_error_captcha };
    const message = $derived( result.errorCode ? codeMessages[ result.errorCode ]() : result.error );
</script>

<li class="border-b border-zinc-200 bg-red-50 px-4 py-3 dark:border-zinc-800 dark:bg-red-950/30">
    <div class="grid items-center gap-3 md:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_6rem_auto]">
        <div class="min-w-0">
            <span class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_not_created()}</span>

            {#if editing}
                <Input
                    class="mt-1 font-sans"
                    type="url"
                    bind:value={result.row.url}
                    aria-label={m.results_fix_label()}
                    aria-describedby={messageId}
                />
            {:else}
                <span class="block truncate text-sm">{result.row.url}</span>
            {/if}

            <p class="mt-1 flex items-center gap-1.5 text-sm text-red-700 dark:text-red-400" id={messageId}>
                <Icon name="error" class="size-3.5" />
                {message}
            </p>
        </div>

        {#if othersKept}
            <p class="text-sm text-zinc-600 dark:text-zinc-400">{m.results_others_kept()}</p>
        {:else}
            <span class="hidden md:block"></span>
        {/if}

        <div class="flex items-center justify-between gap-3 md:contents">
            <div>
                <Badge color="red" rounded>{m.results_state_failed()}</Badge>
            </div>

            <div class="flex gap-1.5 md:justify-end">
                {#if !editing}
                    <Button size="xs" color="alternative" onclick={() => ( editing = true )}>{m.results_fix()}</Button>
                {/if}

                <Button size="xs" color="alternative" disabled={!canRetry} onclick={onretry}>
                    {m.results_retry()}
                </Button>
            </div>
        </div>
    </div>
</li>
