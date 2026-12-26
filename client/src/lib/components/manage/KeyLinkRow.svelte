<script lang="ts">
    /**
     * One link of a management key: its slug, its target address, its states, the button opening it and, while other
     * links share the key, the button detaching it. The link being managed is marked and offers no opening. Detaching
     * asks once more on the row itself, since the link leaves the webhook, the MQTT broker and the reminder of the
     * key, and since its new key is shown once. A creator who detaches the link being managed goes on with its new
     * key, and the question says so. A disabled link and a link under review cannot be detached, and the row says why.
     * The refusals of the API show on the row, in a region that stays mounted so screen readers announce them.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import * as m from "#lib/locales/messages.js";
    import type { Link } from "#lib/api/types.js";
    import Badge from "flowbite-svelte/Badge.svelte";
    import { onEscape } from "#lib/utils/browser.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { NEUTRAL_BADGE } from "#lib/config/badges.js";
    import { manager } from "#lib/state/manager.svelte.js";
    import { isLinkLocked, isUnderReview } from "#lib/utils/manage.js";

    let {
        link,
        isCurrent,
        isShared,
        running,
        disabled,
        error,
        onopen,
        ondetach
    }: {
        link: Link;
        isCurrent: boolean;
        isShared: boolean;
        running: "open" | "detach" | null;
        disabled: boolean;
        error: string | null;
        onopen: () => void;
        ondetach: () => Promise<void>;
    } = $props();

    const confirmId = $props.id();
    const helpId = `${ confirmId }-help`;
    const detachId = `${ confirmId }-detach`;

    const isOwnKey = $derived( isCurrent && manager.role === "owner" );
    const lockReason = $derived.by( () =>
    {
        if ( !isShared || !isLinkLocked( link ) )
        {
            return null;
        }

        return isUnderReview( link ) ? m.manage_detach_locked_reported() : m.manage_detach_locked_disabled();
    } );

    let isConfirming = $state( false );
    let confirmation = $state<HTMLElement | null>( null );

    /**
     * Asks once more on the row, and moves the focus to the question, since the button pressed is gone.
     *
     * @author Claude
     */
    const ask = async (): Promise<void> =>
    {
        isConfirming = true;
        await tick();
        confirmation?.focus();
    };

    /**
     * Closes the question and gives the focus back to the button that asked it.
     *
     * @author Claude
     */
    const cancel = async (): Promise<void> =>
    {
        isConfirming = false;
        await tick();
        document.getElementById( detachId )?.focus();
    };

    /**
     * Detaches the link once the reader confirmed it. A refusal gives the focus back to the button, as the reader may
     * try again; otherwise the list moves it to the new key.
     *
     * @author Claude
     */
    const confirm = async (): Promise<void> =>
    {
        await ondetach();
        isConfirming = false;
        await tick();

        if ( error )
        {
            document.getElementById( detachId )?.focus();
        }
    };
</script>

<li class="grid gap-2 px-4 py-3 md:grid-cols-[minmax(0,1fr)_auto] md:items-center md:gap-4">
    <div class="min-w-0">
        <P class="flex items-center gap-2 font-mono font-medium text-zinc-950 dark:text-zinc-50">
            <span class="truncate max-sm:wrap-anywhere max-sm:whitespace-normal" title={link.slug}>{link.slug}</span>

            {#if isCurrent}
                <Badge class={[ "shrink-0 font-sans", NEUTRAL_BADGE ]} color="gray" rounded>{m.manage_key_links_current()}</Badge>
            {/if}
        </P>

        <P class="text-sm text-zinc-600 dark:text-zinc-400"><span class="block truncate max-sm:line-clamp-2 max-sm:wrap-anywhere max-sm:whitespace-normal" title={link.url}>{link.url}</span></P>

        {#if isConfirming}
            <P class="mt-2 text-sm font-medium text-zinc-950 dark:text-zinc-50" id={confirmId}>
                {m.manage_detach_title( { slug: link.slug } )}
            </P>

            <P class="max-w-reading text-sm text-zinc-600 dark:text-zinc-400" id={helpId}>{isOwnKey ? m.manage_detach_help_current() : m.manage_detach_help()}</P>
        {:else if lockReason}
            <P class="mt-0.5 text-xs text-zinc-600 dark:text-zinc-400">{lockReason}</P>
        {/if}

        <div role="status">
            {#if error}
                <P class="mt-1 flex items-start gap-1.5 text-sm text-red-700 dark:text-red-400">
                    <Icon name="error" class="mt-0.5 size-3.5 shrink-0" />
                    {error}
                </P>
            {/if}
        </div>
    </div>

    {#if isConfirming}
        <div
            class="flex flex-wrap items-center gap-2 md:justify-end"
            role="group"
            tabindex="-1"
            aria-labelledby={confirmId}
            aria-describedby={helpId}
            bind:this={confirmation}
            {@attach onEscape( () => running !== null || void cancel() )}
        >
            <Button class="min-h-11 sm:min-h-0" size="xs" color="alternative" disabled={running !== null} onclick={cancel}>{m.common_cancel()}</Button>

            <ConfirmButton label={m.manage_detach_confirm()} running={running !== null} onclick={() => void confirm()} />
        </div>
    {:else}
        <div class="flex flex-wrap items-center gap-3 md:justify-end">
            <LinkBadges {link} />

            {#if !isCurrent || isShared}
                <div class="flex items-center gap-1.5">
                    {#if !isCurrent}
                        <Button
                            class="min-h-11 gap-1.5 sm:min-h-0"
                            size="xs"
                            color="alternative"
                            {disabled}
                            aria-label={m.manage_search_open_label( { slug: link.slug } )}
                            onclick={onopen}
                        >
                            {#if running === "open"}
                                <Spinner size="4" color="gray" />
                            {/if}

                            {m.manage_search_open()}
                        </Button>
                    {/if}

                    {#if isShared}
                        <Button
                            id={detachId}
                            class="min-h-11 sm:min-h-0"
                            size="xs"
                            color="alternative"
                            disabled={disabled || lockReason !== null}
                            aria-label={m.manage_detach_label( { slug: link.slug } )}
                            onclick={ask}
                        >
                            {m.manage_detach()}
                        </Button>
                    {/if}
                </div>
            {/if}
        </div>
    {/if}
</li>
