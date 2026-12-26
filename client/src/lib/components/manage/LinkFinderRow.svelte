<script lang="ts">
    /**
     * One link of the administrator's search: the box that selects it for the actions on several links, its slug, its
     * target address, its age, its visits and its states, the button opening its management, and the menu of quick
     * actions that spare opening it (see LinkRowMenu). Deleting asks once more on the row itself, as the actions of a
     * managed link do: its buttons give way to the question, a cancel button and the confirmation. The outcome of an
     * action shows on the row, in a region that stays mounted so screen readers announce it.
     *
     * @author Claude
     */
    import { tick } from "svelte";
    import P from "flowbite-svelte/P.svelte";
    import LinkBadges from "./LinkBadges.svelte";
    import * as m from "#lib/locales/messages.js";
    import LinkRowMenu from "./LinkRowMenu.svelte";
    import { shortUrl } from "#lib/utils/links.js";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import ConfirmButton from "./ConfirmButton.svelte";
    import Spinner from "flowbite-svelte/Spinner.svelte";
    import { formatApiDate } from "#lib/utils/format.js";
    import { visitCount } from "#lib/utils/statistics.js";
    import Checkbox from "flowbite-svelte/Checkbox.svelte";
    import { manager } from "#lib/state/manager.svelte.js";
    import { deleteLink, setLinkEnabled } from "#lib/api/manage.js";
    import type { Link, ApiError, FoundLink } from "#lib/api/types.js";
    import { copyText, onEscape, focusAfterUpdate } from "#lib/utils/browser.js";

    let {
        link,
        selected,
        opening,
        disabled,
        error,
        onselect,
        onopen,
        onchange,
        ondelete
    }: {
        link: FoundLink;
        selected: boolean;
        opening: boolean;
        disabled: boolean;
        error: string | null;
        onselect: ( isSelected: boolean ) => void;
        onopen: () => void;
        onchange: ( link: Link ) => void;
        ondelete: () => void;
    } = $props();

    const confirmId = $props.id();
    const helpId = `${ confirmId }-help`;
    const openId = `${ confirmId }-open`;

    let isConfirming = $state( false );
    let confirmation = $state<HTMLElement | null>( null );
    let running = $state( false );
    let outcome = $state<{ text: string; failed: boolean } | null>( null );

    const message = $derived( error === null ? outcome : { text: error, failed: true } );

    /**
     * Tells on the row why the API refused an action, in its own words.
     *
     * @param failure Error body of the API, or `network` when no answer came back.
     * @author Claude
     */
    const fail = ( failure: ApiError | "network" ): void =>
    {
        outcome = { text: failure === "network" ? m.common_error_network() : failure.message, failed: true };
    };

    /**
     * Copies the short link and says so on the row.
     *
     * @author Claude
     */
    const copy = async (): Promise<void> =>
    {
        const isCopied = await copyText( shortUrl( link.slug ) );

        outcome = isCopied ? { text: m.common_copied(), failed: false } : { text: m.manage_row_copy_failed(), failed: true };
    };

    /**
     * Disables an enabled link or enables a disabled one.
     *
     * @author Claude
     */
    const toggleState = async (): Promise<void> =>
    {
        running = true;

        const result = await setLinkEnabled( link.id, manager.key, !link.enabled );

        running = false;

        if ( result.ok )
        {
            outcome = { text: result.data.enabled ? m.manage_row_enabled() : m.manage_row_disabled(), failed: false };
            onchange( result.data );
        }
        else
        {
            fail( result.error );
        }
    };

    /**
     * Asks once more on the row before deleting, and moves the focus to the question, since the menu item that asked
     * for it is gone.
     *
     * @author Claude
     */
    const askDelete = async (): Promise<void> =>
    {
        isConfirming = true;
        await tick();
        confirmation?.focus();
    };

    /**
     * Deletes the link once the administrator confirmed it.
     *
     * @author Claude
     */
    const remove = async (): Promise<void> =>
    {
        running = true;

        const result = await deleteLink( link.id, manager.key );

        running = false;
        isConfirming = false;

        if ( result.ok )
        {
            ondelete();
        }
        else
        {
            fail( result.error );
            await focusAfterUpdate( openId );
        }
    };

    /**
     * Closes the question and moves the focus to the first button of the row: the menu that asked it would open again.
     *
     * @author Claude
     */
    const cancel = (): void =>
    {
        isConfirming = false;
        void focusAfterUpdate( openId );
    };
</script>

<li class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-2 px-4 max-sm:gap-x-0 py-3 md:grid-cols-[auto_minmax(0,1fr)_auto] md:items-center md:gap-x-4">
    <Checkbox
        class="me-0"
        classes={{ div: "min-h-6 min-w-6 self-start pt-1 max-sm:min-h-11 max-sm:min-w-11 md:self-center md:pt-0" }}
        bind:checked={() => selected, onselect}
    >
        <span class="sr-only">{m.manage_bulk_select( { slug: link.slug } )}</span>
    </Checkbox>

    <div class="min-w-0">
        <P
            class="font-mono font-medium text-zinc-950 dark:text-zinc-50"
        >
            <span class="block truncate max-sm:wrap-anywhere max-sm:whitespace-normal" title={link.slug}>{link.slug}</span>
        </P>

        <P class="text-sm text-zinc-600 dark:text-zinc-400"><span class="block truncate max-sm:line-clamp-2 max-sm:wrap-anywhere max-sm:whitespace-normal" title={link.url}>{link.url}</span></P>

        <P class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-400">
            {m.manage_row_facts( { date: formatApiDate( link.createdAt ), visits: visitCount( link.totalVisits ) } )}
        </P>

        {#if isConfirming}
            <P
                class="mt-1 max-w-reading text-sm text-zinc-600 dark:text-zinc-400"
                id={helpId}
            >
                {m.manage_action_delete_help()}
            </P>
        {/if}

        <div role="status">
            {#if message}
                <P class={[ "mt-1 flex items-start gap-1.5 text-sm", message.failed ? "text-red-700 dark:text-red-400" : "text-zinc-950 dark:text-zinc-50" ]}>
                    <Icon name={message.failed ? "error" : "check"} class="mt-0.5 size-3.5 shrink-0" />
                    {message.text}
                </P>
            {/if}
        </div>
    </div>

    {#if isConfirming}
        <div
            class="flex flex-wrap items-center gap-2 max-md:col-span-2 md:justify-end"
            role="group"
            tabindex="-1"
            aria-labelledby={confirmId}
            aria-describedby={helpId}
            bind:this={confirmation}
            {@attach onEscape( () => running || cancel() )}
        >
            <P class="text-sm font-medium text-zinc-950 dark:text-zinc-50" id={confirmId}>
                {m.manage_row_delete_title( { slug: link.slug } )}
            </P>

            <Button
                class="min-h-11 sm:min-h-0"
                size="xs"
                color="alternative"
                disabled={running}
                onclick={cancel}
            >
                {m.common_cancel()}
            </Button>

            <ConfirmButton
                label={m.manage_action_delete_confirm()}
                icon="trash"
                destructive
                {running}
                onclick={() => void remove()}
            />
        </div>
    {:else}
        <div class="flex flex-wrap items-center gap-3 max-md:col-start-2 md:justify-end">
            <LinkBadges {link} />

            <div class="flex flex-wrap items-center gap-1.5 max-md:ms-auto">
                <Button
                    id={openId}
                    class="min-h-11 gap-1.5 sm:min-h-0"
                    size="xs"
                    color="alternative"
                    disabled={disabled || running}
                    aria-label={m.manage_search_open_label( { slug: link.slug } )}
                    onclick={onopen}
                >
                    {#if opening}
                        <Spinner size="4" color="gray" />
                    {/if}

                    {m.manage_search_open()}
                </Button>

                <LinkRowMenu
                    {link}
                    {disabled}
                    {running}
                    oncopy={copy}
                    ontoggle={toggleState}
                    ondelete={askDelete}
                />
            </div>
        </div>
    {/if}
</li>
