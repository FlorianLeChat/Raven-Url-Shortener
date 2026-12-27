<script lang="ts">
    /**
     * Opening of the home page: what the service is, a field that carries the addresses typed there to the shortener,
     * and a picture of the links it hands out, beside them from 1024px and below them on smaller screens. The title, the
     * lead and the form rise one after the other as the page opens. Several addresses pasted one per line stay apart,
     * and take the place of a list this tab kept; an empty field opens the shortener on that list. From 1024px the preview floats on a soft primary glow, left out on smaller screens
     * where its blur would widen the page. The arrow of the button leans forward on hover. A reader who asked to
     * reduce motion sees them in place. While the administrator has closed the creation of links, a line under the
     * form says so before the reader goes and types their addresses.
     *
     * @author Claude
     */
    import { goto } from "$app/navigation";
    import { resolve } from "$app/paths";
    import P from "flowbite-svelte/P.svelte";
    import * as m from "#lib/locales/messages.js";
    import IntroPreview from "./IntroPreview.svelte";
    import Input from "flowbite-svelte/Input.svelte";
    import Label from "flowbite-svelte/Label.svelte";
    import Icon from "#lib/components/ui/Icon.svelte";
    import Button from "flowbite-svelte/Button.svelte";
    import { GLOW_BUTTON } from "#lib/config/buttons.js";
    import { access } from "#lib/state/access.svelte.js";
    import { shortener } from "#lib/state/shortener.svelte.js";
    import PageTitle from "#lib/components/ui/PageTitle.svelte";

    const titleId = $props.id();
    const fieldId = `${ titleId }-address`;

    let draft = $state( "" );

    /**
     * Starts a new list with the typed addresses, then opens the shortener.
     *
     * @param event Submission of the form.
     * @author Claude
     */
    const start = ( event: SubmitEvent ): void =>
    {
        event.preventDefault();
        shortener.startWith( draft );
        void goto( resolve( "/shorten" ) );
    };

    /**
     * Keeps apart the addresses pasted one per line, which a field of one line would join, in place of the selection.
     *
     * @param event Paste into the field.
     * @author Claude
     */
    const onpaste = ( event: ClipboardEvent ): void =>
    {
        const text = event.clipboardData?.getData( "text" ).trim() ?? "";

        if ( text.includes( "\n" ) )
        {
            const field = event.currentTarget as HTMLInputElement;
            const before = field.value.slice( 0, field.selectionStart ?? undefined );
            const after = field.value.slice( field.selectionEnd ?? field.value.length );

            event.preventDefault();
            draft = `${ before } ${ text } ${ after }`.trim().split( /\s+/ ).join( " " );
        }
    };
</script>

<section class="grid grid-cols-[minmax(0,1fr)] items-center gap-10 lg:grid-cols-[minmax(0,1fr)_25rem] lg:gap-16" aria-labelledby={titleId}>
    <div>
        <PageTitle
            class="text-4xl motion-safe:animate-rise sm:text-5xl"
            id={titleId}
            keyword={m.home_title_keyword()}
            tone="sunrise"
            title={m.home_title()}
        />

        <P class="mt-4 max-w-reading text-lg text-zinc-600 motion-safe:animate-rise dark:text-zinc-400" style="animation-delay: 90ms">
            {m.home_lead()}
        </P>

        <form class="mt-8 max-w-reading motion-safe:animate-rise" style:animation-delay="180ms" onsubmit={start}>
            <Label class="mb-1.5" for={fieldId}>{m.addresses_paste_label()}</Label>

            <div class="flex flex-wrap gap-2 max-sm:flex-col">
                <Input
                    id={fieldId}
                    class="sm:w-auto sm:min-w-48 sm:flex-1"
                    inputmode="url"
                    autocapitalize="none"
                    autocomplete="off"
                    spellcheck={false}
                    bind:value={draft}
                    {onpaste}
                    placeholder={m.addresses_paste_placeholder()}
                />

                <Button class={`group shrink-0 gap-2 ${ GLOW_BUTTON }`} type="submit" color="primary" shadow>
                    {m.home_start()}
                    <Icon name="forward" class="size-4 transition-transform duration-200 motion-safe:group-hover:translate-x-1" />
                </Button>
            </div>

            <div role="status">
                {#if !access.canCreate}
                    <P class="mt-3 flex max-w-reading items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                        <Icon name="lock" class="mt-0.75 size-3.5 shrink-0" />
                        {m.home_closed()}
                    </P>
                {/if}
            </div>
        </form>
    </div>

    <div class="relative isolate">
        <div class="absolute -inset-8 -z-10 hidden rounded-full bg-primary-500/15 blur-3xl lg:block dark:bg-primary-500/10"></div>

        <IntroPreview />
    </div>
</section>
