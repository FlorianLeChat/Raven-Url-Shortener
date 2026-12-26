<script lang="ts">
    /**
     * Dialog shown when the reader leaves a page while secrets shown once are not saved: the results of the shortener,
     * or the management page after it issued a key. It says that the secrets are lost for good, and offers to download
     * them before going on, to stay, or to leave anyway. Changes typed and not saved ask too: they have nothing to
     * download, so the caller gives no `ondownload` and staying is the main button. The page asks for it by setting
     * `pending`, the departure to run. A navigation to another page is held through `beforeNavigate` and run again once
     * the reader chooses to go, as a move through the history or as a load of the page, the way out of a page they
     * leave; a navigation inside the page belongs to that page. Closing or reloading the tab opens the dialog of the
     * browser, the only one that can hold it, while secrets shown once are not saved: they would be lost for good.
     * Typed changes do not hold the tab. With `keepsDocument`, a departure to another page of the site stays in the
     * document, for a page that keeps its session in memory. With `staysInMemory`, what is typed survives a move inside
     * the site, so only a link that loads the page again asks. It is a Flowbite `Modal` without the library's close
     * button, whose name is in English: Escape or a click outside keeps the reader on the page, as "Stay on this page"
     * does. The main button comes first, so it takes the focus when the dialog opens, and leaving anyway comes last, in
     * red. Once closed, the dialog gives the focus back to the control that opened it, which the library leaves on the
     * page itself.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Modal from "flowbite-svelte/Modal.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { goto, beforeNavigate } from "$app/navigation";
    import type { PathnameWithSearchOrHash } from "$app/types";

    let { title = m.common_leave_title(), text, hasUnsaved, staysInMemory = false, keepsDocument = false, ondownload, pending = $bindable() }: {
        title?: string;
        text: string;
        hasUnsaved: boolean;
        staysInMemory?: boolean;
        keepsDocument?: boolean;
        ondownload?: () => void;
        pending: ( () => void ) | null;
    } = $props();

    const titleId = $props.id();
    const textId = `${ titleId }-text`;

    let isLeaving = false;
    let opener: Element | null = null;

    $effect.pre( () =>
    {
        if ( pending !== null )
        {
            opener = document.activeElement;
        }
    } );

    /**
     * Gives the focus back to the control that opened the dialog, unless the departure moved it elsewhere. The dialog
     * holds the focus until it has left the page, right after its closing transition.
     *
     * @author Claude
     */
    const restoreFocus = (): void =>
    {
        setTimeout( () =>
        {
            const isFocusLost = document.activeElement === document.body;

            if ( isFocusLost && opener instanceof HTMLElement )
            {
                opener.focus();
            }
        } );
    };

    beforeNavigate( ( navigation ) =>
    {
        const target = navigation.to?.url;
        const staysOnPage = target === undefined || target.pathname === page.url.pathname;

        if ( isLeaving || !hasUnsaved || ( staysInMemory && !navigation.willUnload ) )
        {
            return;
        }

        if ( navigation.type === "leave" )
        {
            if ( ondownload )
            {
                navigation.cancel();
            }

            return;
        }

        if ( staysOnPage )
        {
            return;
        }

        navigation.cancel();

        const delta = navigation.type === "popstate" ? navigation.delta : null;

        pending = () =>
        {
            isLeaving = true;

            if ( delta !== null )
            {
                window.history.go( delta );

                return;
            }

            if ( keepsDocument && !navigation.willUnload )
            {
                const root = new URL( resolve( "/" ), window.location.href ).href;

                void goto( resolve( `/${ target.href.slice( root.length ) }` as PathnameWithSearchOrHash ) );

                return;
            }

            window.location.assign( target );
        };
    } );

    /**
     * Runs the departure the reader asked for, after downloading the secrets when asked to.
     *
     * @param download Whether the secrets are saved first.
     * @author Claude
     */
    const leave = ( download: boolean ): void =>
    {
        const departure = pending;

        if ( download )
        {
            ondownload?.();
        }

        pending = null;
        departure?.();
    };
</script>

<Modal
    size="md"
    dismissable={false}
    aria-labelledby={titleId}
    aria-describedby={textId}
    onoutroend={restoreFocus}
    bind:open={() => pending !== null, ( open ) =>
    {
        if ( !open )
        {
            pending = null;
        }
    }}
>
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
            <Icon name={ondownload ? "key" : "alert"} class="size-4.5" />
        </span>

        <div class="grid gap-2">
            <Heading class="text-lg font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
                {title}
            </Heading>

            <P class="text-sm leading-6 text-zinc-600 dark:text-zinc-400" id={textId}>{text}</P>
        </div>
    </div>

    <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
        {#if ondownload}
            <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow onclick={() => leave( true )}>
                <Icon name="download" />
                {m.common_leave_download()}
            </Button>
        {/if}

        <Button
            class={ondownload ? undefined : GLOW_BUTTON}
            color={ondownload ? "alternative" : "primary"}
            shadow={!ondownload}
            onclick={() => ( pending = null )}
        >
            {m.common_leave_stay()}
        </Button>

        <Button class="text-red-700 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300" color="alternative" onclick={() => leave( false )}>
            {m.common_leave_confirm()}
        </Button>
    </div>
</Modal>
