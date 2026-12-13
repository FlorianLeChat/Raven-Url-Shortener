<script lang="ts">
    /**
     * Dialog shown when the reader leaves the results while API keys or webhook secrets shown once are not saved:
     * "Shorten more links", the back button of the browser, a link of the header or the footer. It says that the
     * secrets are lost for good once the page is left, and offers to download them before going on, to stay, or to
     * leave anyway. A navigation to another page is held through `beforeNavigate` and run again once the reader
     * chooses to go, as a move through the history or as a load of the page, the way out of a page they leave; a navigation inside the shortener page belongs to its steps, which hold it themselves. Closing
     * the tab is left to the browser: only its own dialog could hold it, and the site shows none.
     * It is a Flowbite `Modal` without the library's close button, whose name is in English: Escape or a click
     * outside keeps the reader on the page, as "Stay on this page" does. The download comes first, so it takes the
     * focus when the dialog opens, and leaving anyway comes last, in red.
     *
     * @author Claude
     */
    import { page } from "$app/state";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import Modal from "flowbite-svelte/Modal.svelte";
    import { beforeNavigate } from "$app/navigation";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { saveSecrets } from "#lib/utils/secrets.js";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import Heading from "flowbite-svelte/Heading.svelte";
    import { shortener } from "#lib/state/shortener.svelte.js";

    const titleId = $props.id();

    let isLeaving = false;

    beforeNavigate( ( navigation ) =>
    {
        const target = navigation.to?.url;
        const staysOnPage = target === undefined || target.pathname === page.url.pathname;

        if ( isLeaving || navigation.type === "leave" || staysOnPage || !shortener.hasUnsavedSecrets )
        {
            return;
        }

        navigation.cancel();

        const delta = navigation.type === "popstate" ? navigation.delta : null;

        shortener.requestLeave( () =>
        {
            isLeaving = true;

            if ( delta !== null )
            {
                window.history.go( delta );

                return;
            }

            window.location.assign( target );
        } );
    } );

    /**
     * Runs the departure the reader asked for, after downloading the secrets when asked to.
     *
     * @param download Whether the secrets are saved first.
     * @author Claude
     */
    const leave = ( download: boolean ): void =>
    {
        const departure = shortener.pendingLeave;

        if ( download )
        {
            saveSecrets();
        }

        shortener.pendingLeave = null;
        departure?.();
    };
</script>

<Modal
    size="md"
    dismissable={false}
    aria-labelledby={titleId}
    bind:open={() => shortener.pendingLeave !== null, ( open ) =>
    {
        if ( !open )
        {
            shortener.pendingLeave = null;
        }
    }}
>
    <div class="flex items-start gap-3">
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300">
            <Icon name="key" class="size-4.5" />
        </span>

        <div class="grid gap-2">
            <Heading class="text-lg font-semibold text-zinc-950 dark:text-zinc-50" tag="h2" id={titleId}>
                {m.results_leave_title()}
            </Heading>

            <P class="text-sm leading-6 text-zinc-600 dark:text-zinc-400">{m.results_leave_text()}</P>
        </div>
    </div>

    <div class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
        <Button class={`gap-2 ${ GLOW_BUTTON }`} color="primary" shadow onclick={() => leave( true )}>
            <Icon name="download" />
            {m.results_leave_download()}
        </Button>

        <Button color="alternative" onclick={() => ( shortener.pendingLeave = null )}>
            {m.results_leave_stay()}
        </Button>

        <Button class="text-red-700 hover:text-red-800 dark:text-red-400 dark:hover:text-red-300" color="alternative" onclick={() => leave( false )}>
            {m.results_leave_confirm()}
        </Button>
    </div>
</Modal>
